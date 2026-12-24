import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

window.Pusher = Pusher;

let instance;

// Connect only when a signed-in page first uses window.Echo.
Object.defineProperty(window, 'Echo', {
    configurable: true,
    get() {
        instance ??= new Echo({
            broadcaster: 'pusher',
            key: import.meta.env.VITE_PUSHER_APP_KEY,
            cluster: import.meta.env.VITE_PUSHER_APP_CLUSTER,
            forceTLS: true,
        });
        return instance;
    },
});
