/**
 * SISTEMA DE CHAMADOS - JAVASCRIPT DE INTERFACE
 * Melhorias de UX e Acessibilidade
 */

class InterfaceManager {
    constructor() {
        this.init();
    }

    init() {
        this.setupKeyboardNavigation();
        this.setupCardInteractions();
        this.setupFilterAnimations();
        this.setupLoadingStates();
        this.setupTooltips();
        this.setupResponsiveHelpers();
    }

    // Navegação por teclado melhorada
    setupKeyboardNavigation() {
        // Cards navegáveis por teclado
        const cards = document.querySelectorAll('.chamado-card');
        cards.forEach((card, index) => {
            card.setAttribute('tabindex', '0');
            card.addEventListener('keydown', (e) => {
                if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    const link = card.querySelector('a');
                    if (link) link.click();
                }
            });
        });

        // Filtros navegáveis
        const filterLinks = document.querySelectorAll('.filter-group a');
        filterLinks.forEach(link => {
            link.addEventListener('keydown', (e) => {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    link.click();
                }
            });
        });
    }

    // Interações dos cards
    setupCardInteractions() {
        const cards = document.querySelectorAll('.chamado-card');

        cards.forEach(card => {
            // Hover states melhorados
            card.addEventListener('mouseenter', () => {
                card.style.transform = 'translateY(-4px) scale(1.02)';
            });

            card.addEventListener('mouseleave', () => {
                card.style.transform = 'translateY(0) scale(1)';
            });

            // Click feedback
            card.addEventListener('click', (e) => {
                if (!e.target.closest('a')) {
                    card.style.transform = 'scale(0.98)';
                    setTimeout(() => {
                        card.style.transform = '';
                    }, 150);
                }
            });
        });
    }

    // Animações dos filtros
    setupFilterAnimations() {
        const filterLinks = document.querySelectorAll('.filter-group a');

        filterLinks.forEach(link => {
            link.addEventListener('mouseenter', () => {
                link.style.transform = 'translateX(4px)';
            });

            link.addEventListener('mouseleave', () => {
                if (!link.classList.contains('ativo')) {
                    link.style.transform = 'translateX(0)';
                }
            });
        });
    }

    // Estados de loading
    setupLoadingStates() {
        // Adicionar loading a links que fazem requisições
        const actionLinks = document.querySelectorAll('a[href*="status="], a[href*="?acao="]');

        actionLinks.forEach(link => {
            link.addEventListener('click', () => {
                const card = link.closest('.chamado-card') || link.closest('.filter-group');
                if (card) {
                    card.classList.add('loading');
                }
            });
        });
    }

    // Tooltips informativos
    setupTooltips() {
        // Adicionar tooltips aos badges
        const badges = document.querySelectorAll('.badge-status, .badge-priority');

        badges.forEach(badge => {
            const text = badge.textContent.trim();
            badge.setAttribute('data-tooltip', `Status: ${text}`);
            badge.classList.add('tooltip');
        });

        // Tooltips para botões
        const buttons = document.querySelectorAll('.btn-novo, .theme-toggle, .btn-logout');

        buttons.forEach(button => {
            const label = button.getAttribute('aria-label') || button.textContent.trim();
            button.setAttribute('data-tooltip', label);
            button.classList.add('tooltip');
        });
    }

    // Helpers responsivos
    setupResponsiveHelpers() {
        // Detectar mudanças de tamanho de tela
        const mediaQuery = window.matchMedia('(max-width: 768px)');
        const handleResize = (e) => {
            document.body.classList.toggle('mobile-view', e.matches);
        };

        mediaQuery.addEventListener('change', handleResize);
        handleResize(mediaQuery);

        // Touch feedback para mobile
        if ('ontouchstart' in window) {
            document.body.classList.add('touch-device');

            const interactiveElements = document.querySelectorAll('.chamado-card, .btn-novo, .filter-group a');

            interactiveElements.forEach(element => {
                element.addEventListener('touchstart', () => {
                    element.style.transform = 'scale(0.98)';
                });

                element.addEventListener('touchend', () => {
                    setTimeout(() => {
                        element.style.transform = '';
                    }, 150);
                });
            });
        }
    }

    // Método para mostrar notificações
    showNotification(message, type = 'info') {
        const notification = document.createElement('div');
        notification.className = `notification notification-${type}`;
        notification.textContent = message;
        notification.style.cssText = `
            position: fixed;
            top: 20px;
            right: 20px;
            background: var(--${type === 'success' ? 'success' : type === 'error' ? 'danger' : 'info'});
            color: white;
            padding: 1rem 1.5rem;
            border-radius: var(--radius-md);
            box-shadow: var(--shadow-lg);
            z-index: 10000;
            transform: translateX(100%);
            transition: transform 0.3s ease;
        `;

        document.body.appendChild(notification);

        // Animar entrada
        setTimeout(() => {
            notification.style.transform = 'translateX(0)';
        }, 100);

        // Remover automaticamente
        setTimeout(() => {
            notification.style.transform = 'translateX(100%)';
            setTimeout(() => {
                if (notification.parentNode) {
                    notification.parentNode.removeChild(notification);
                }
            }, 300);
        }, 3000);
    }
}

// Lazy loading para imagens (se houver)
class LazyLoader {
    constructor() {
        this.init();
    }

    init() {
        const images = document.querySelectorAll('img[data-src]');

        if ('IntersectionObserver' in window) {
            const imageObserver = new IntersectionObserver((entries, observer) => {
                entries.forEach(entry => {
                    if (entry.isIntersecting) {
                        const img = entry.target;
                        img.src = img.dataset.src;
                        img.classList.remove('lazy');
                        imageObserver.unobserve(img);
                    }
                });
            });

            images.forEach(img => imageObserver.observe(img));
        } else {
            // Fallback para browsers sem IntersectionObserver
            images.forEach(img => {
                img.src = img.dataset.src;
            });
        }
    }
}

// Performance monitoring
class PerformanceMonitor {
    constructor() {
        this.init();
    }

    init() {
        // Monitorar tempo de carregamento
        window.addEventListener('load', () => {
            const loadTime = performance.now();
            console.log(`Página carregada em ${loadTime.toFixed(2)}ms`);

            // Enviar dados de performance (se necessário)
            this.trackPerformance();
        });

        // Monitorar interações
        this.trackInteractions();
    }

    trackPerformance() {
        if ('performance' in window && 'getEntriesByType' in performance) {
            const navigation = performance.getEntriesByType('navigation')[0];
            const paint = performance.getEntriesByType('paint');

            console.log('Performance Metrics:', {
                domContentLoaded: navigation.domContentLoadedEventEnd - navigation.domContentLoadedEventStart,
                loadComplete: navigation.loadEventEnd - navigation.loadEventStart,
                firstPaint: paint.find(entry => entry.name === 'first-paint')?.startTime,
                firstContentfulPaint: paint.find(entry => entry.name === 'first-contentful-paint')?.startTime
            });
        }
    }

    trackInteractions() {
        let interactionCount = 0;

        document.addEventListener('click', () => {
            interactionCount++;
            if (interactionCount % 10 === 0) {
                console.log(`${interactionCount} interações registradas`);
            }
        });
    }
}

// Inicializar quando DOM estiver pronto
document.addEventListener('DOMContentLoaded', () => {
    // Verificar se já existe um themeManager
    if (typeof window.themeManager !== 'undefined') {
        console.log('Interface Manager inicializando...');

        // Inicializar melhorias de interface
        new InterfaceManager();
        new LazyLoader();
        new PerformanceMonitor();

        console.log('✅ Interface melhorada carregada');
    }
});

// Exportar para uso global
window.InterfaceManager = InterfaceManager;
window.LazyLoader = LazyLoader;
window.PerformanceMonitor = PerformanceMonitor;