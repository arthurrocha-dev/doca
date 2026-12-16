import { createHmac, timingSafeEqual } from 'node:crypto';

/**
 * Confere o bilhete emitido pelo painel (App\Incus\TerminalTicket):
 * base64url(json) "." base64url(hmac-sha256(segredo, base64url(json))).
 * Devolve o conteúdo ou lança um Error com o motivo.
 */
export function verifyTicket(ticket, secret, now = Date.now() / 1000) {
    if (typeof ticket !== 'string' || ticket.length > 2048) {
        throw new Error('bilhete inválido');
    }

    const [payload, signature] = ticket.split('.');

    if (!payload || !signature) {
        throw new Error('bilhete inválido');
    }

    const expected = createHmac('sha256', secret).update(payload).digest();
    const given = Buffer.from(signature, 'base64url');

    if (given.length !== expected.length || !timingSafeEqual(given, expected)) {
        throw new Error('assinatura inválida');
    }

    const data = JSON.parse(Buffer.from(payload, 'base64url').toString('utf8'));

    if (typeof data.exp !== 'number' || data.exp < now) {
        throw new Error('bilhete expirado');
    }

    if (!/^[a-z][a-z0-9-]{0,61}[a-z0-9]$/.test(data.instance ?? '')) {
        throw new Error('nome de instância inválido');
    }

    if (!/^[a-z_][a-z0-9_-]{0,31}$/.test(data.user ?? '')) {
        throw new Error('usuário inválido');
    }

    if (typeof data.nonce !== 'string' || data.nonce.length < 16) {
        throw new Error('bilhete inválido');
    }

    return data;
}

/**
 * Guarda os nonces já usados até o bilhete expirar: cada bilhete abre uma
 * única sessão, mesmo que vaze (log de proxy, histórico do navegador).
 */
export class NonceRegistry {
    #used = new Map();

    consume(nonce, expiresAt) {
        const now = Date.now() / 1000;

        for (const [key, exp] of this.#used) {
            if (exp < now) {
                this.#used.delete(key);
            }
        }

        if (this.#used.has(nonce)) {
            return false;
        }

        this.#used.set(nonce, expiresAt);

        return true;
    }
}
