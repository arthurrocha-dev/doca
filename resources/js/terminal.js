import { Terminal } from '@xterm/xterm';
import { FitAddon } from '@xterm/addon-fit';
import '@xterm/xterm/css/xterm.css';

/**
 * Terminal da Doca: pede um bilhete de uso único ao componente Livewire da
 * página e abre o WebSocket no mesmo endereço do painel (/terminal/ws).
 * Mensagens para o servidor: {type: 'input', data} e {type: 'resize', cols, rows}.
 */
function mount(element) {
    const component = window.Livewire.find(element.closest('[wire\\:id]').getAttribute('wire:id'));
    const status = element.querySelector('[data-status]');
    const terminal = new Terminal({
        cursorBlink: true,
        fontFamily: 'ui-monospace, SFMono-Regular, Menlo, Consolas, monospace',
        fontSize: 14,
        theme: { background: '#0b1726', foreground: '#e2e8f0', cursor: '#38bdf8' },
    });
    const fit = new FitAddon();
    let socket = null;

    const frame = element.querySelector('[data-frame]');

    // A caixa vai até o fim da janela: com altura fixa (ex.: 70vh) mais o
    // cabeçalho do painel, em telas baixas as últimas linhas ficavam fora.
    const sizeFrame = () => {
        const top = frame.getBoundingClientRect().top + window.scrollY;
        frame.style.height = `${Math.max(240, window.innerHeight - top - 32)}px`;
    };

    sizeFrame();
    terminal.loadAddon(fit);
    terminal.open(element.querySelector('[data-screen]'));
    fit.fit();
    document.fonts?.ready.then(() => fit.fit());
    window.addEventListener('resize', sizeFrame);

    const setStatus = (text) => {
        status.textContent = text;
    };

    const send = (message) => {
        if (socket?.readyState === WebSocket.OPEN) {
            socket.send(JSON.stringify(message));
        }
    };

    async function connect() {
        setStatus('Conectando…');

        const response = await component.call('ticket');

        if (response.error) {
            setStatus(response.error);

            return;
        }

        const scheme = window.location.protocol === 'https:' ? 'wss' : 'ws';
        const query = new URLSearchParams({ ticket: response.ticket, cols: terminal.cols, rows: terminal.rows });

        socket = new WebSocket(`${scheme}://${window.location.host}${response.path}?${query}`);
        socket.binaryType = 'arraybuffer';

        socket.onopen = () => {
            setStatus('Conectado');
            terminal.focus();
        };

        socket.onmessage = (event) => {
            terminal.write(typeof event.data === 'string' ? event.data : new Uint8Array(event.data));
        };

        socket.onclose = (event) => {
            setStatus(event.reason ? `Desconectado: ${event.reason}` : 'Desconectado');
            terminal.write('\r\n\x1b[33m[sessão encerrada]\x1b[0m\r\n');
        };
    }

    terminal.onData((data) => send({ type: 'input', data }));
    terminal.onResize(({ cols, rows }) => send({ type: 'resize', cols, rows }));
    new ResizeObserver(() => fit.fit()).observe(element.querySelector('[data-screen]'));

    element.querySelector('[data-reconnect]').addEventListener('click', () => {
        socket?.close();
        terminal.reset();
        connect();
    });

    connect().catch((error) => setStatus(`Não foi possível abrir: ${error?.message ?? error}`));
}

function mountAll() {
    document.querySelectorAll('[data-doca-terminal]:not([data-mounted])').forEach((element) => {
        element.dataset.mounted = '1';
        mount(element);
    });
}

if (window.Livewire?.all?.().length) {
    mountAll();
} else {
    document.addEventListener('livewire:initialized', mountAll, { once: true });
}
