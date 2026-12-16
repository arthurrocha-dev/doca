import { strict as assert } from 'node:assert';
import { createHmac } from 'node:crypto';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import { NonceRegistry, verifyTicket } from '../ticket.mjs';

const SECRET = 'segredo-de-teste-com-mais-de-32-caracteres';

function sign(data, secret = SECRET) {
    const payload = Buffer.from(JSON.stringify(data)).toString('base64url');

    return `${payload}.${createHmac('sha256', secret).update(payload).digest('base64url')}`;
}

const valid = () => ({ instance: 'farol', user: 'harvox', issued_to: 1, exp: Date.now() / 1000 + 60, nonce: 'n'.repeat(32) });

test('aceita o bilhete emitido pelo painel (PHP)', () => {
    const fixture = JSON.parse(readFileSync(new URL('./fixtures/php-ticket.json', import.meta.url)));
    const data = verifyTicket(fixture.ticket, fixture.secret);

    assert.equal(data.instance, 'farol');
    assert.equal(data.user, 'harvox');
    assert.equal(data.issued_to, 7);
});

test('aceita um bilhete válido', () => {
    assert.equal(verifyTicket(sign(valid()), SECRET).instance, 'farol');
});

test('recusa assinatura de outro segredo', () => {
    assert.throws(() => verifyTicket(sign(valid(), 'outro-segredo-qualquer-com-32-caracteres!'), SECRET), /assinatura/);
});

test('recusa conteúdo adulterado', () => {
    const [, signature] = sign(valid()).split('.');
    const forged = Buffer.from(JSON.stringify({ ...valid(), instance: 'outra' })).toString('base64url');

    assert.throws(() => verifyTicket(`${forged}.${signature}`, SECRET), /assinatura/);
});

test('recusa bilhete expirado', () => {
    assert.throws(() => verifyTicket(sign({ ...valid(), exp: Date.now() / 1000 - 1 }), SECRET), /expirado/);
});

test('recusa nomes que poderiam escapar do caminho da API ou do comando', () => {
    assert.throws(() => verifyTicket(sign({ ...valid(), instance: '../../1.0' }), SECRET), /instância/);
    assert.throws(() => verifyTicket(sign({ ...valid(), user: 'root; rm -rf /' }), SECRET), /usuário/);
});

test('recusa lixo', () => {
    for (const ticket of [undefined, '', 'abc', 'a.b.c', 'x'.repeat(5000)]) {
        assert.throws(() => verifyTicket(ticket, SECRET));
    }
});

test('cada nonce abre uma única sessão', () => {
    const registry = new NonceRegistry();
    const exp = Date.now() / 1000 + 60;

    assert.equal(registry.consume('abc', exp), true);
    assert.equal(registry.consume('abc', exp), false);
    assert.equal(registry.consume('def', exp), true);
});
