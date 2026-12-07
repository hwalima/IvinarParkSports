import type Echo from 'laravel-echo';

/**
 * One socket per page, opened only where Reverb runs (the venue server).
 * Without VITE_REVERB_APP_KEY the libraries are never even downloaded and
 * pages poll instead.
 */

type Connection = Echo<'reverb'>;

let pending: Promise<Connection | null> | null = null;

export function socketConfigured(): boolean {
    return Boolean(import.meta.env.VITE_REVERB_APP_KEY);
}

export function connect(): Promise<Connection | null> {
    if (!socketConfigured()) {
        return Promise.resolve(null);
    }

    pending ??= (async () => {
        try {
            const [{ default: EchoClass }, { default: Pusher }] =
                await Promise.all([
                    import('laravel-echo'),
                    import('pusher-js'),
                ]);
            (window as unknown as { Pusher: unknown }).Pusher = Pusher;
            const scheme = String(
                import.meta.env.VITE_REVERB_SCHEME ?? 'https',
            );
            const port = Number(
                import.meta.env.VITE_REVERB_PORT ??
                    (scheme === 'https' ? 443 : 80),
            );

            return new EchoClass({
                broadcaster: 'reverb',
                key: String(import.meta.env.VITE_REVERB_APP_KEY),
                wsHost: String(
                    import.meta.env.VITE_REVERB_HOST ||
                        window.location.hostname,
                ),
                wsPort: port,
                wssPort: port,
                forceTLS: scheme === 'https',
                enabledTransports: ['ws', 'wss'],
            });
        } catch {
            return null;
        }
    })();

    return pending;
}

/** True while the socket is connected; pages then poll only as a safety net. */
export async function onConnectionChange(
    callback: (connected: boolean) => void,
): Promise<() => void> {
    const echo = await connect();
    if (echo === null) {
        callback(false);

        return () => {};
    }

    const pusher = (
        echo.connector as unknown as {
            pusher: {
                connection: {
                    state: string;
                    bind: (
                        event: string,
                        fn: (s: { current: string }) => void,
                    ) => void;
                    unbind: (
                        event: string,
                        fn: (s: { current: string }) => void,
                    ) => void;
                };
            };
        }
    ).pusher;
    const handler = (states: { current: string }) =>
        callback(states.current === 'connected');
    pusher.connection.bind('state_change', handler);
    callback(pusher.connection.state === 'connected');

    return () => pusher.connection.unbind('state_change', handler);
}

/**
 * Listen for one broadcast name on public channels. Returns a function
 * that leaves them again.
 */
export async function listen(
    channels: string[],
    event: string,
    callback: (payload: Record<string, unknown>) => void,
): Promise<() => void> {
    const echo = await connect();
    if (echo === null) {
        return () => {};
    }

    for (const name of channels) {
        echo.channel(name).listen(`.${event}`, callback);
    }

    return () => {
        for (const name of channels) {
            echo.channel(name).stopListening(`.${event}`, callback);
        }
    };
}
