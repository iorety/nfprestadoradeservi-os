// PWA Install Manager
(function() {
    let deferredPrompt = null;

    // Register Service Worker
    if ('serviceWorker' in navigator) {
        window.addEventListener('load', () => {
            navigator.serviceWorker.register('./service-worker.js')
                .then(reg => console.log('SW registrado:', reg.scope))
                .catch(err => console.log('SW erro:', err));
        });
    }

    // Capture the install prompt
    window.addEventListener('beforeinstallprompt', (e) => {
        e.preventDefault();
        deferredPrompt = e;
        showInstallButton();
    });

    function showInstallButton() {
        // Remove existing button if any
        const existing = document.getElementById('pwa-install-btn');
        if (existing) existing.remove();

        const btn = document.createElement('button');
        btn.id = 'pwa-install-btn';
        btn.innerHTML = '<i class="fas fa-download"></i> Instalar App';
        btn.title = 'Instalar no celular ou computador';
        btn.style.cssText = `
            position: fixed;
            bottom: 20px;
            right: 20px;
            z-index: 9999;
            background: linear-gradient(135deg, #6366f1, #ec4899);
            color: #fff;
            border: none;
            border-radius: 50px;
            padding: 14px 24px;
            font-size: 15px;
            font-weight: 600;
            font-family: 'Inter', sans-serif;
            cursor: pointer;
            box-shadow: 0 8px 30px rgba(99,102,241,0.4);
            display: flex;
            align-items: center;
            gap: 8px;
            transition: all 0.3s ease;
            animation: pwa-bounce 2s ease infinite;
        `;

        // Add animation
        if (!document.getElementById('pwa-install-styles')) {
            const style = document.createElement('style');
            style.id = 'pwa-install-styles';
            style.textContent = `
                @keyframes pwa-bounce {
                    0%, 100% { transform: translateY(0); }
                    50% { transform: translateY(-6px); }
                }
                #pwa-install-btn:hover {
                    transform: scale(1.05) !important;
                    box-shadow: 0 12px 40px rgba(99,102,241,0.5) !important;
                    animation: none !important;
                }
            `;
            document.head.appendChild(style);
        }

        btn.addEventListener('click', async () => {
            if (!deferredPrompt) return;
            deferredPrompt.prompt();
            const { outcome } = await deferredPrompt.userChoice;
            if (outcome === 'accepted') {
                btn.remove();
            }
            deferredPrompt = null;
        });

        document.body.appendChild(btn);
    }

    // Hide button after install
    window.addEventListener('appinstalled', () => {
        const btn = document.getElementById('pwa-install-btn');
        if (btn) btn.remove();
        deferredPrompt = null;
    });
})();
