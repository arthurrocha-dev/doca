import { createServer } from 'node:http';
import { WebSocketServer } from 'ws';
import { Incus } from './incus.mjs';
import { NonceRegistry, verifyTicket } from './ticket.mjs';

/**
 * Serviço de terminal da Doca. Só é alcançável pela rede interna do Docker
 * (o FrankenPHP encaminha /terminal/ws para cá). Cada conexão precisa de um
 * bilhete assinado pelo painel, de uso único, para uma instância específica.
 */
const config = {
    port: Number(process.env.TERMINAL_PORT ?? 8081),
    secret: process.env.DOCA_TERMINAL_SECRET ?? '',
    socket: process.env.DOCA_INCUS_SOCKET ?? '/run/incus-host/unix.socket',
    project: process.env.DOCA_INCUS_PROJECT ?? 'default',
    allowedOrigins: (process.env.TERMINAL_ALLOWED_ORIGINS ?? 'http://localhost:8080').split(',').map((o) => o.trim()),
    maxSessions: Number(process.env.TERMINAL_MAX_SESSIONS ?? 8),
    idleMinutes: Number(process.env.TERMINAL_IDLE_MINUTES ?? 30),
};

if (config.secret.length < 32) {
    console.error('DOCA_TERMINAL_SECRET ausente ou curto demais (mínimo 32 caracteres).');
    process.exit(1);
}

const incus = new Incus(config.socket, config.project);
const nonces = new NonceRegistry();
const log = (message, extra = {}) => console.log(JSON.stringify({ time: new Date().toISOString(), message, ...extra }));

const server = createServer((req, res) => {
    res.writeHead(req.url === '/health' ? 200 : 404).end();
});

const wss = new WebSocketServer({ noServer: true, maxPayload: 64 * 1024 });

server.on('upgrade', (req, socket, head) => {
    const url = new URL(req.url, 'http://terminal');
    const reject = (status, reason) => {
        log('conexão recusada', { reason });
        socket.end(`HTTP/1.1 ${status}\r\nConnection: close\r\n\r\n`);
    };

    if (url.pathname !== '/terminal/ws') {
        return reject('404 Not Found', 'caminho');
    }

    // Impede que outro site aberto no navegador use o túnel (CSWSH).
    if (!config.allowedOrigins.includes(req.headers.origin)) {
        return reject('403 Forbidden', `origem ${req.headers.origin}`);
    }

    if (wss.clients.size >= config.maxSessions) {
        return reject('503 Service Unavailable', 'limite de sessões');
    }

    let ticket;

    try {
        ticket = verifyTicket(url.searchParams.get('ticket'), config.secret);
    } catch (error) {
        return reject('401 Unauthorized', error.message);
    }

    if (!nonces.consume(ticket.nonce, ticket.exp)) {
        return reject('401 Unauthorized', 'bilhete já usado');
    }

    const cols = clamp(url.searchParams.get('cols'), 20, 500, 80);
    const rows = clamp(url.searchParams.get('rows'), 5, 200, 24);

    wss.handleUpgrade(req, socket, head, (browser) => bridge(browser, ticket, cols, rows));
});

async function bridge(browser, ticket, cols, rows) {
    const session = { instance: ticket.instance, user: ticket.user, panelUser: ticket.issued_to };
    let shell;

    try {
        await incus.assertManagedAndRunning(ticket.instance);
        shell = await incus.openShell(ticket.instance, ticket.user, cols, rows);
    } catch (error) {
        log('falha ao abrir shell', { ...session, error: error.message });
        browser.close(1011, truncate(error.message));

        return;
    }

    log('sessão aberta', session);

    let idle;
    const touch = () => {
        clearTimeout(idle);
        idle = setTimeout(() => browser.close(1000, 'inativo'), config.idleMinutes * 60 * 1000);
    };
    touch();

    shell.onOutput((chunk) => browser.readyState === browser.OPEN && browser.send(chunk));

    browser.on('message', (raw) => {
        touch();
        let message;

        try {
            message = JSON.parse(raw.toString());
        } catch {
            return;
        }

        if (message.type === 'input' && typeof message.data === 'string') {
            shell.data.send(Buffer.from(message.data, 'utf8'));
        } else if (message.type === 'resize') {
            shell.control.send(JSON.stringify({
                command: 'window-resize',
                args: { width: String(clamp(message.cols, 20, 500, 80)), height: String(clamp(message.rows, 5, 200, 24)) },
            }));
        }
    });

    const closeAll = () => {
        clearTimeout(idle);
        for (const socket of [shell.data, shell.control, browser]) {
            if (socket.readyState === socket.OPEN || socket.readyState === socket.CONNECTING) {
                socket.close();
            }
        }
    };

    shell.data.on('close', () => {
        log('sessão encerrada', session);
        closeAll();
    });
    shell.data.on('error', closeAll);
    browser.on('close', closeAll);
    browser.on('error', closeAll);
}

function clamp(value, min, max, fallback) {
    const number = Number.parseInt(value, 10);

    return Number.isFinite(number) ? Math.min(max, Math.max(min, number)) : fallback;
}

function truncate(text) {
    return Buffer.from(String(text)).subarray(0, 120).toString();
}

server.listen(config.port, () => log('terminal ouvindo', { port: config.port, origins: config.allowedOrigins }));

for (const signal of ['SIGTERM', 'SIGINT']) {
    process.on(signal, () => {
        wss.clients.forEach((client) => client.close(1001, 'serviço reiniciando'));
        server.close(() => process.exit(0));
    });
}
