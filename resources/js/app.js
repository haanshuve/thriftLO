import './bootstrap';

import Alpine from 'alpinejs';
import megaMenu from './mega-menu';
import { chatList, chatRoom, registerChatUnread } from './chat';

window.Alpine = Alpine;

Alpine.data('megaMenu', megaMenu);
// Chat real-time lewat polling ringan (tanpa WebSocket)
Alpine.data('chatRoom', chatRoom);
Alpine.data('chatList', chatList);
registerChatUnread(Alpine);

Alpine.start();

// Scanner QR hanya dimuat di halaman yang punya kartu verifikasi token
document.querySelectorAll('[data-qr-scanner]').forEach((root) => {
    import('./qr-scanner').then(({ default: initQrScanner }) => initQrScanner(root));
});
