import { request } from 'node:http';
import WebSocket from 'ws';

/**
 * Cliente mínimo da API do Incus pelo socket unix: só o necessário para
 * abrir um shell interativo numa instância gerenciada pela Doca.
 */
export class Incus {
    constructor(socketPath, project) {
        this.socketPath = socketPath;
        this.project = project;
    }

    call(method, path, body) {
        const separator = path.includes('?') ? '&' : '?';
        const payload = body === undefined ? undefined : JSON.stringify(body);

        return new Promise((resolve, reject) => {
            const req = request({
                socketPath: this.socketPath,
                method,
                path: `${path}${separator}project=${encodeURIComponent(this.project)}`,
                headers: payload ? { 'Content-Type': 'application/json', 'Content-Length': Buffer.byteLength(payload) } : {},
                timeout: 15000,
            }, (res) => {
                let raw = '';
                res.setEncoding('utf8');
                res.on('data', (chunk) => { raw += chunk; });
                res.on('end', () => {
                    try {
                        const json = JSON.parse(raw);

                        if (json.type === 'error' || res.statusCode >= 400) {
                            reject(new Error(json.error || `HTTP ${res.statusCode}`));
                        } else {
                            resolve(json);
                        }
                    } catch {
                        reject(new Error(`resposta inválida do Incus (HTTP ${res.statusCode})`));
                    }
                });
            });

            req.on('timeout', () => req.destroy(new Error('Incus não respondeu')));
            req.on('error', reject);

            if (payload) {
                req.write(payload);
            }

            req.end();
        });
    }

    async assertManagedAndRunning(instance) {
        const { metadata } = await this.call('GET', `/1.0/instances/${encodeURIComponent(instance)}`);

        if (metadata?.config?.['user.managed-by'] !== 'doca') {
            throw new Error('instância não é gerenciada pela Doca');
        }

        if (metadata?.status !== 'Running') {
            throw new Error('instância não está ligada');
        }
    }

    /**
     * Abre "su -l <usuario>" com PTY e devolve os WebSockets de dados e de
     * controle (redimensionar a janela).
     */
    async openShell(instance, user, cols, rows) {
        const { operation, metadata } = await this.call('POST', `/1.0/instances/${encodeURIComponent(instance)}/exec`, {
            command: ['su', '-l', user],
            environment: { TERM: 'xterm-256color', LANG: 'C.UTF-8' },
            'wait-for-websocket': true,
            interactive: true,
            width: cols,
            height: rows,
        });

        const fds = metadata?.metadata?.fds ?? {};
        const id = metadata?.id ?? operation.split('/').pop();
        const open = (secret) => new WebSocket(
            `ws+unix://${this.socketPath}:/1.0/operations/${id}/websocket?secret=${encodeURIComponent(secret)}`,
        );

        const data = open(fds['0']);
        const control = open(fds.control);

        // A primeira saída (o prompt) pode chegar no mesmo pacote da abertura
        // da conexão, antes de alguém ouvir: guarda até onOutput ser chamado.
        let pending = [];
        let consumer = null;
        data.on('message', (chunk) => (consumer ? consumer(chunk) : pending.push(chunk)));

        const onOutput = (callback) => {
            consumer = callback;
            pending.forEach((chunk) => callback(chunk));
            pending = [];
        };

        await Promise.all([data, control].map((socket) => new Promise((resolve, reject) => {
            socket.once('open', resolve);
            socket.once('error', reject);
        })));

        return { data, control, onOutput };
    }
}
