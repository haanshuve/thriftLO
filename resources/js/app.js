import './bootstrap';

import Alpine from 'alpinejs';
import megaMenu from './mega-menu';

window.Alpine = Alpine;

Alpine.data('megaMenu', megaMenu);

Alpine.start();

// Scanner QR hanya dimuat di halaman yang punya kartu verifikasi token
document.querySelectorAll('[data-qr-scanner]').forEach((root) => {
    import('./qr-scanner').then(({ default: initQrScanner }) => initQrScanner(root));
});
