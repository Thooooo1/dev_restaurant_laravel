import axios from 'axios';
window.axios = axios;

window.axios.defaults.headers.common['X-Requested-With'] = 'XMLHttpRequest';

// Hệ thống sử dụng HTTP Polling ổn định trên shared hosting; không tự động mở WebSocket Reverb khi chưa bật.
if (import.meta.env.VITE_REVERB_ENABLED === 'true') {
    import('./echo');
}
