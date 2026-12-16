import { strict as assert } from 'node:assert';
import { spawn } from 'node:child_process';
import { createHmac } from 'node:crypto';
import { createServer } from 'node:http';
import { mkdtempSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { after, before, test } from 'node:test';
import WebSocket, { WebSocketServer } from 'ws';

const SECRET = 'segredo-de-teste-com-mais-de-32-caracteres';
const PORT = 18000 + Math.floor(Math.random() * 1000);
const ORIGIN = 'http://localhost:8080';
const socketPath = join(mkdtempSync(join(tmpdir(), 'doca-incus-')), 'unix.socket');
const seen = { exec: [], control: [] };
let fakeIncus;
let service;

function ticket(overrides = {}) {
    const payload = Buffer.from(JSON.stringify({
        instance: 'farol', user: 'harvox', issued_to: 1, exp: Date.now() / 1000 + 60,
        nonce: Math.random().toString(36).repeat(4), ...overrides,
    })).toString('base64url');

    return `${payload}.${createHmac('sha256', SECRET).update(payload).digest('base64url')}`;
}

/** Imita a API do Incus pelo socket unix: GET instância, POST exec e os WebSockets da operação. */
function startFakeIncus() {
    const wss = new WebSocketServer({ noServer: true });
    const server = createServer((req, res) => {
        let body = '';
        req.on('data', (c) => { body += c; });
        req.on('end', () => {
            const reply = (json) => res.writeHead(200, { 'Content-Type': 'application/json' }).end(JSON.stringify(json));

            if (req.method === 'GET' && req.url.startsWith('/1.0/instances/farol?')) {
                return reply({ type: 'sync', metadata: { status: 'Running', config: { 'user.managed-by': 'doca' } } });
            }

            if (req.method === 'GET' && req.url.startsWith('/1.0/instances/alheia?')) {
                return reply({ type: 'sync', metadata: { status: 'Running', config: {} } });
            }

            if (req.method === 'POST' && req.url.startsWith('/1.0/instances/farol/exec?')) {
                seen.exec.push(JSON.parse(body));

                return reply({ type: 'async', operation: '/1.0/operations/op1', metadata: { id: 'op1', metadata: { fds: { 0: 'segredo-dados', control: 'segredo-controle' } } } });
            }

            res.writeHead(404).end(JSON.stringify({ type: 'error', error: 'Not Found' }));
        });
    });

    server.on('upgrade', (req, sock, head) => {
        const secret = new URL(req.url, 'http://incus').searchParams.get('secret');
        wss.handleUpgrade(req, sock, head, (ws) => {
            if (secret === 'segredo-dados') {
                ws.send(Buffer.from('bem-vindo\r\n'));
                ws.on('message', (data) => (data.toString() === 'exit\r' ? ws.close() : ws.send(Buffer.from(`eco:${data}`))));
            } else {
                ws.on('message', (data) => seen.control.push(JSON.parse(data.toString())));
            }
        });
    });

    return new Promise((resolve) => server.listen(socketPath, () => resolve(server)));
}

function connect(query, origin = ORIGIN) {
    return new WebSocket(`ws://127.0.0.1:${PORT}/terminal/ws?${new URLSearchParams(query)}`, { origin });
}

function rejection(ws) {
    return new Promise((resolve) => {
        ws.on('unexpected-response', (_req, res) => resolve(res.statusCode));
        ws.on('open', () => resolve('open'));
    });
}

before(async () => {
    fakeIncus = await startFakeIncus();
    service = spawn(process.execPath, ['server.mjs'], {
        cwd: new URL('..', import.meta.url).pathname,
        env: { ...process.env, TERMINAL_PORT: String(PORT), DOCA_TERMINAL_SECRET: SECRET, DOCA_INCUS_SOCKET: socketPath, TERMINAL_ALLOWED_ORIGINS: ORIGIN },
        stdio: ['ignore', 'pipe', 'inherit'],
    });
    await new Promise((resolve) => service.stdout.on('data', (d) => d.toString().includes('terminal ouvindo') && resolve()));
});

after(() => {
    service.kill();
    fakeIncus.close();
});

test('abre o shell do usuário do droplet e repassa entrada, saída e redimensionamento', async () => {
    const ws = connect({ ticket: ticket(), cols: 100, rows: 30 });
    const received = [];
    ws.on('message', (data) => received.push(data.toString()));

    await new Promise((resolve) => ws.on('open', resolve));
    await new Promise((resolve) => setTimeout(resolve, 100));
    ws.send(JSON.stringify({ type: 'input', data: 'ls\r' }));
    ws.send(JSON.stringify({ type: 'resize', cols: 120, rows: 40 }));
    await new Promise((resolve) => setTimeout(resolve, 150));

    assert.deepEqual(seen.exec[0].command, ['su', '-l', 'harvox']);
    assert.equal(seen.exec[0].interactive, true);
    assert.equal(seen.exec[0]['wait-for-websocket'], true);
    assert.deepEqual([seen.exec[0].width, seen.exec[0].height], [100, 30]);
    assert.ok(received.includes('bem-vindo\r\n'));
    assert.ok(received.includes('eco:ls\r'));
    assert.deepEqual(seen.control.at(-1), { command: 'window-resize', args: { width: '120', height: '40' } });

    const closed = new Promise((resolve) => ws.on('close', resolve));
    ws.send(JSON.stringify({ type: 'input', data: 'exit\r' }));
    await closed;
});

test('o mesmo bilhete não abre duas sessões', async () => {
    const t = ticket();
    const first = connect({ ticket: t });
    assert.equal(await rejection(first), 'open');
    first.close();

    assert.equal(await rejection(connect({ ticket: t })), 401);
});

test('recusa outra origem, bilhete forjado e instância que não é da Doca', async () => {
    assert.equal(await rejection(connect({ ticket: ticket() }, 'https://site-malicioso.example')), 403);
    assert.equal(await rejection(connect({ ticket: `${ticket().split('.')[0]}.assinaturafalsa` })), 401);

    const foreign = connect({ ticket: ticket({ instance: 'alheia' }) });
    const code = await new Promise((resolve) => foreign.on('close', (c) => resolve(c)));
    assert.equal(code, 1011);
});
