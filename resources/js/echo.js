import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

const reverbEnabled = import.meta.env.VITE_REVERB_ENABLED === 'true';
const reverbKey = import.meta.env.VITE_REVERB_APP_KEY;
const reverbHost = import.meta.env.VITE_REVERB_HOST;
const isLocalTarget = reverbHost === 'localhost' || reverbHost === '127.0.0.1';
const isLocalBrowser = typeof window !== 'undefined'
    && (window.location.hostname === 'localhost' || window.location.hostname === '127.0.0.1');

// Only initialize Echo when explicitly enabled and not pointing browsers to localhost from a live domain
if (reverbEnabled && reverbKey && reverbHost && (!isLocalTarget || isLocalBrowser)) {
    window.Pusher = Pusher;

    window.Echo = new Echo({
        broadcaster: 'reverb',
        key: reverbKey,
        wsHost: reverbHost,
        wsPort: import.meta.env.VITE_REVERB_PORT ?? 80,
        wssPort: import.meta.env.VITE_REVERB_PORT ?? 443,
        forceTLS: (import.meta.env.VITE_REVERB_SCHEME ?? 'https') === 'https',
        enabledTransports: ['ws', 'wss'],
    });
}
