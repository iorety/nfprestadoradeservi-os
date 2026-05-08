/**
 * App Mobile - Navegação e comportamento nativo
 */
(function() {
    'use strict';

    // Detectar página atual
    const path = window.location.pathname;
    const page = path.substring(path.lastIndexOf('/') + 1).replace('.php', '') || 'index';

    // Configuração da navegação
    const navItems = [
        { id: 'home',     icon: '🏠', label: 'Início',    href: 'index.php',                  pages: ['index'] },
        { id: 'chamados', icon: '📋', label: 'Chamados',  href: 'meus_chamados_prestador.php', pages: ['meus_chamados_prestador'] },
        { id: 'novo',     icon: '➕', label: 'Novo',      href: 'novo_chamado.php',            pages: ['novo_chamado'] },
        { id: 'admin',    icon: '⚙️', label: 'Admin',     href: 'admin_local.php',             pages: ['admin_local', 'prestadores_local', 'equipamentos_admin', 'iluminacao_publica_admin', 'notificacoes_celular_admin', 'relatorio_chamados_admin'] },
        { id: 'perfil',   icon: '👤', label: 'Perfil',    href: '#perfil',                     pages: [] }
    ];

    // Verificar tipo de usuário (lido do body data-attribute)
    const userType = document.body.dataset.userType || 'usuario';
    const isAdmin = userType === 'admin';
    const isPrestador = userType === 'prestador';

    // Ajustar navegação por tipo de usuário
    if (!isAdmin) {
        const adminIdx = navItems.findIndex(i => i.id === 'admin');
        if (adminIdx !== -1) {
            navItems[adminIdx] = { id: 'notif', icon: '🔔', label: 'Alertas', href: '#notificacoes', pages: [] };
        }
    }

    if (!isPrestador) {
        const chamadosIdx = navItems.findIndex(i => i.id === 'chamados');
        if (chamadosIdx !== -1) {
            navItems[chamadosIdx] = { id: 'chamados', icon: '📋', label: 'Chamados', href: 'index.php?status=meus', pages: [] };
        }
    }

    // Criar Bottom Navigation
    function createBottomNav() {
        const nav = document.createElement('nav');
        nav.className = 'bottom-nav';
        nav.setAttribute('role', 'navigation');
        nav.setAttribute('aria-label', 'Navegação principal');

        navItems.forEach(item => {
            const isActive = item.pages.includes(page);
            const a = document.createElement('a');
            a.href = item.href;
            a.className = 'bottom-nav-item' + (isActive ? ' active' : '');
            a.setAttribute('aria-label', item.label);

            // Badge de notificações
            const badgeCount = item.id === 'notif' ? getNotificationCount() : 0;
            const badgeHtml = badgeCount > 0 ? `<span class="nav-badge">${badgeCount}</span>` : '';

            a.innerHTML = `
                <span class="nav-icon">${item.icon}</span>
                <span class="nav-label">${item.label}</span>
                ${badgeHtml}
            `;

            // Perfil: abrir modal de senha
            if (item.id === 'perfil') {
                a.addEventListener('click', function(e) {
                    e.preventDefault();
                    const modalSenha = document.getElementById('modalAlterarSenha');
                    if (modalSenha) {
                        modalSenha.style.display = 'flex';
                    } else {
                        showToast('Perfil: ' + (document.querySelector('.user-name')?.textContent?.trim() || 'Usuário'));
                    }
                });
            }

            // Alertas/notificações
            if (item.id === 'notif') {
                a.addEventListener('click', function(e) {
                    e.preventDefault();
                    showToast('Sem novas notificações');
                });
            }

            nav.appendChild(a);
        });

        document.body.appendChild(nav);
    }

    // Obter contagem de notificações
    function getNotificationCount() {
        const badge = document.querySelector('.notification-badge');
        return badge ? parseInt(badge.textContent) || 0 : 0;
    }

    // Toast notification
    function showToast(message, duration) {
        duration = duration || 2500;
        let toast = document.querySelector('.toast-mobile');
        if (!toast) {
            toast = document.createElement('div');
            toast.className = 'toast-mobile';
            document.body.appendChild(toast);
        }
        toast.textContent = message;
        toast.classList.add('show');
        setTimeout(function() { toast.classList.remove('show'); }, duration);
    }
    window.showToast = showToast;

    // Criar FAB (Floating Action Button) para novo chamado
    function createFAB() {
        if (page === 'novo_chamado' || page === 'login_local' || page === 'login' || page === 'iluminacao_publica' || page === 'consulta_protocolo_publico') return;

        const fab = document.createElement('a');
        fab.href = 'novo_chamado.php';
        fab.className = 'fab-new-chamado';
        fab.innerHTML = '+';
        fab.setAttribute('aria-label', 'Novo chamado');
        document.body.appendChild(fab);
    }

    // Esconder bottom nav ao rolar para baixo, mostrar ao rolar para cima
    function setupScrollBehavior() {
        let lastScroll = 0;
        const nav = document.querySelector('.bottom-nav');
        const fab = document.querySelector('.fab-new-chamado');
        if (!nav) return;

        let ticking = false;
        window.addEventListener('scroll', function() {
            if (!ticking) {
                window.requestAnimationFrame(function() {
                    var currentScroll = window.pageYOffset;
                    if (currentScroll > lastScroll && currentScroll > 100) {
                        nav.classList.add('hidden');
                        if (fab) fab.style.transform = 'translateY(80px)';
                    } else {
                        nav.classList.remove('hidden');
                        if (fab) fab.style.transform = 'translateY(0)';
                    }
                    lastScroll = currentScroll;
                    ticking = false;
                });
                ticking = true;
            }
        }, { passive: true });
    }

    // Animação de transição de página
    function setupPageTransitions() {
        var main = document.querySelector('main') || document.querySelector('.content') || document.querySelector('.container');
        if (main) {
            main.classList.add('page-transition');
        }
    }

    // Vibração háptica em ações (se suportado)
    function haptic(type) {
        type = type || 'light';
        if (!navigator.vibrate) return;
        switch (type) {
            case 'light': navigator.vibrate(10); break;
            case 'medium': navigator.vibrate(25); break;
            case 'success': navigator.vibrate([10, 50, 10]); break;
        }
    }
    window.haptic = haptic;

    // Efeito ripple nos toques
    function setupRippleEffect() {
        document.addEventListener('touchstart', function(e) {
            var target = e.target.closest('.bottom-nav-item, .quick-action-btn, .btn, button, .chamado-card, .ticket-card');
            if (!target) return;
            haptic('light');
        }, { passive: true });
    }

    // Pull to refresh
    function setupPullToRefresh() {
        let startY = 0;
        let pulling = false;
        const indicator = document.createElement('div');
        indicator.className = 'pull-indicator';
        indicator.textContent = '↻ Atualizando...';
        document.body.appendChild(indicator);

        document.addEventListener('touchstart', function(e) {
            if (window.scrollY === 0) {
                startY = e.touches[0].clientY;
                pulling = true;
            }
        }, { passive: true });

        document.addEventListener('touchmove', function(e) {
            if (!pulling) return;
            var diff = e.touches[0].clientY - startY;
            if (diff > 80 && window.scrollY === 0) {
                indicator.classList.add('visible');
            }
        }, { passive: true });

        document.addEventListener('touchend', function() {
            if (indicator.classList.contains('visible')) {
                setTimeout(function() {
                    window.location.reload();
                }, 300);
            }
            pulling = false;
            indicator.classList.remove('visible');
        }, { passive: true });
    }

    // Sidebar drawer controller (mobile filters)
    function setupSidebarDrawer() {
        var sidebar = document.querySelector('.sidebar');
        var filterBtn = document.getElementById('mobileFilterToggle');
        if (!sidebar) return;

        // Criar overlay
        var overlay = document.createElement('div');
        overlay.className = 'sidebar-overlay';
        document.body.appendChild(overlay);

        function openSidebar() {
            sidebar.classList.add('open');
            overlay.classList.add('active');
            document.body.style.overflow = 'hidden';
        }

        function closeSidebar() {
            sidebar.classList.remove('open');
            overlay.classList.remove('active');
            document.body.style.overflow = '';
        }

        if (filterBtn) {
            filterBtn.addEventListener('click', openSidebar);
        }
        overlay.addEventListener('click', closeSidebar);

        // Swipe to close
        var touchStartX = 0;
        sidebar.addEventListener('touchstart', function(e) {
            touchStartX = e.touches[0].clientX;
        }, { passive: true });
        sidebar.addEventListener('touchend', function(e) {
            var diff = touchStartX - e.changedTouches[0].clientX;
            if (diff > 60) closeSidebar();
        }, { passive: true });
    }

    // Standalone detection
    function isStandalone() {
        return window.matchMedia('(display-mode: standalone)').matches ||
               window.navigator.standalone === true;
    }

    // Inicializar
    function init() {
        // Não inicializar nas páginas públicas sem login
        var publicPages = ['login_local', 'login', 'iluminacao_publica', 'consulta_protocolo_publico'];
        var isPublicPage = publicPages.indexOf(page) !== -1;

        document.body.classList.add('app-mode');

        if (!isPublicPage) {
            createBottomNav();
            createFAB();
            setupScrollBehavior();
            setupSidebarDrawer();
        }

        setupPageTransitions();
        setupRippleEffect();
        setupPullToRefresh();

        if (isStandalone()) {
            document.body.classList.add('standalone-mode');
        }
    }

    // Esperar DOM
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
