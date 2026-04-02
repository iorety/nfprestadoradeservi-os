/**
 * MELHORIAS PARA USUÁRIOS LEIGOS - JavaScript Interativo
 * Sistema de Chamados - 2026
 *
 * Este arquivo implementa todas as funcionalidades interativas
 * para tornar o sistema mais amigável para usuários leigos.
 */

class UserFriendlyInterface {
    constructor() {
        this.init();
    }

    init() {
        this.setupOnboarding();
        this.setupTooltips();
        this.setupFeedbackSystem();
        this.setupLoadingStates();
        this.setupConfirmationDialogs();
        this.setupKeyboardNavigation();
        this.checkFirstTimeUser();
    }

    // ========================================
    // ONBOARDING SYSTEM
    // ========================================

    setupOnboarding() {
        // Verificar se é primeiro acesso
        if (!localStorage.getItem('onboarding_completed')) {
            this.showOnboarding();
        }

        // Event listeners para botões de onboarding
        document.addEventListener('click', (e) => {
            if (e.target.matches('.btn-skip, .btn-start')) {
                this.hideOnboarding();
            }
        });
    }

    checkFirstTimeUser() {
        // Verificar se é primeiro acesso baseado em localStorage
        const isFirstTime = !localStorage.getItem('user_visited_before');

        if (isFirstTime) {
            localStorage.setItem('user_visited_before', 'true');
            // Mostrar onboarding após um pequeno delay
            setTimeout(() => {
                this.showOnboarding();
            }, 1000);
        }
    }

    showOnboarding() {
        const onboardingHTML = `
            <div class="onboarding-overlay" id="onboarding-overlay">
                <div class="onboarding-modal">
                    <h2>🎉 Bem-vindo ao Sistema de Chamados!</h2>
                    <div class="onboarding-steps">
                        <div class="onboarding-step">
                            <div class="onboarding-step-icon">1</div>
                            <div class="onboarding-step-content">
                                <h3>Crie seus chamados facilmente</h3>
                                <p>Use o botão "Novo Chamado" para reportar problemas ou solicitar ajuda.</p>
                            </div>
                        </div>
                        <div class="onboarding-step">
                            <div class="onboarding-step-icon">2</div>
                            <div class="onboarding-step-content">
                                <h3>Acompanhe o andamento</h3>
                                <p>Veja o status dos seus chamados com cores intuitivas e acompanhe as atualizações.</p>
                            </div>
                        </div>
                        <div class="onboarding-step">
                            <div class="onboarding-step-icon">3</div>
                            <div class="onboarding-step-content">
                                <h3>Comunique-se diretamente</h3>
                                <p>Adicione comentários e converse com os prestadores de serviço.</p>
                            </div>
                        </div>
                    </div>
                    <div class="onboarding-actions">
                        <button class="btn btn-skip">Pular Tutorial</button>
                        <button class="btn btn-primary btn-start">Começar a Usar</button>
                    </div>
                </div>
            </div>
        `;

        document.body.insertAdjacentHTML('beforeend', onboardingHTML);

        // Animação de entrada
        setTimeout(() => {
            document.getElementById('onboarding-overlay').style.opacity = '1';
        }, 100);
    }

    hideOnboarding() {
        const overlay = document.getElementById('onboarding-overlay');
        if (overlay) {
            overlay.style.opacity = '0';
            setTimeout(() => {
                overlay.remove();
                localStorage.setItem('onboarding_completed', 'true');
            }, 300);
        }
    }

    // ========================================
    // TOOLTIPS EXPLICATIVOS
    // ========================================

    setupTooltips() {
        // Adicionar tooltips automaticamente em elementos com data-tooltip
        document.addEventListener('mouseover', (e) => {
            const tooltip = e.target.closest('[data-tooltip]');
            if (tooltip && !tooltip.classList.contains('tooltip-friendly')) {
                tooltip.classList.add('tooltip-friendly');
            }
        });
    }

    // ========================================
    // SISTEMA DE FEEDBACK VISUAL
    // ========================================

    setupFeedbackSystem() {
        // Sistema global de mensagens
        window.showFeedback = (message, type = 'info', duration = 3000) => {
            this.showFeedbackMessage(message, type, duration);
        };
    }

    showFeedbackMessage(message, type = 'info', duration = 3000) {
        // Remover mensagens existentes
        this.hideAllFeedbackMessages();

        const feedbackId = `feedback-${Date.now()}`;

        const feedbackHTML = `
            <div class="feedback-message ${type} show" id="${feedbackId}">
                <span class="icon">${this.getFeedbackIcon(type)}</span>
                <span>${message}</span>
            </div>
        `;

        document.body.insertAdjacentHTML('beforeend', feedbackHTML);

        // Auto-hide após duration
        setTimeout(() => {
            this.hideFeedbackMessage(feedbackId);
        }, duration);
    }

    getFeedbackIcon(type) {
        const icons = {
            success: '✅',
            error: '❌',
            warning: '⚠️',
            info: 'ℹ️'
        };
        return icons[type] || icons.info;
    }

    hideAllFeedbackMessages() {
        document.querySelectorAll('.feedback-message').forEach(msg => {
            msg.classList.remove('show');
            setTimeout(() => msg.remove(), 300);
        });
    }

    hideFeedbackMessage(id) {
        const message = document.getElementById(id);
        if (message) {
            message.classList.remove('show');
            setTimeout(() => message.remove(), 300);
        }
    }

    // ========================================
    // LOADING STATES
    // ========================================

    setupLoadingStates() {
        window.showLoading = (message = 'Carregando...') => {
            this.showLoadingOverlay(message);
        };

        window.hideLoading = () => {
            this.hideLoadingOverlay();
        };
    }

    showLoadingOverlay(message = 'Carregando...') {
        // Remover loading existente
        this.hideLoadingOverlay();

        const loadingHTML = `
            <div class="loading-overlay" id="loading-overlay">
                <div class="loading-content">
                    <div class="loading-spinner"></div>
                    <div class="loading-text">${message}</div>
                </div>
            </div>
        `;

        document.body.insertAdjacentHTML('beforeend', loadingHTML);
    }

    hideLoadingOverlay() {
        const overlay = document.getElementById('loading-overlay');
        if (overlay) {
            overlay.style.opacity = '0';
            setTimeout(() => overlay.remove(), 300);
        }
    }

    // ========================================
    // CONFIRMATION DIALOGS
    // ========================================

    setupConfirmationDialogs() {
        window.showConfirmation = (message, title = 'Confirmação', onConfirm = null, onCancel = null) => {
            return this.showConfirmationDialog(message, title, onConfirm, onCancel);
        };
    }

    showConfirmationDialog(message, title = 'Confirmação', onConfirm = null, onCancel = null) {
        return new Promise((resolve) => {
            // Remover dialogs existentes
            this.hideConfirmationDialog();

            const dialogHTML = `
                <div class="confirmation-dialog" id="confirmation-dialog">
                    <h3>${title}</h3>
                    <p>${message}</p>
                    <div class="confirmation-actions">
                        <button class="btn-cancel" id="btn-cancel">Cancelar</button>
                        <button class="btn-confirm" id="btn-confirm">Confirmar</button>
                    </div>
                </div>
            `;

            document.body.insertAdjacentHTML('beforeend', dialogHTML);

            const dialog = document.getElementById('confirmation-dialog');
            const btnConfirm = document.getElementById('btn-confirm');
            const btnCancel = document.getElementById('btn-cancel');

            const handleConfirm = () => {
                this.hideConfirmationDialog();
                if (onConfirm) onConfirm();
                resolve(true);
            };

            const handleCancel = () => {
                this.hideConfirmationDialog();
                if (onCancel) onCancel();
                resolve(false);
            };

            btnConfirm.addEventListener('click', handleConfirm);
            btnCancel.addEventListener('click', handleCancel);

            // ESC key to cancel
            document.addEventListener('keydown', function escHandler(e) {
                if (e.key === 'Escape') {
                    handleCancel();
                    document.removeEventListener('keydown', escHandler);
                }
            });
        });
    }

    hideConfirmationDialog() {
        const dialog = document.getElementById('confirmation-dialog');
        if (dialog) {
            dialog.style.opacity = '0';
            setTimeout(() => dialog.remove(), 300);
        }
    }

    // ========================================
    // NAVEGAÇÃO POR TECLADO
    // ========================================

    setupKeyboardNavigation() {
        document.addEventListener('keydown', (e) => {
            // ESC para fechar modais
            if (e.key === 'Escape') {
                this.hideOnboarding();
                this.hideConfirmationDialog();
                this.hideLoadingOverlay();
            }

            // Enter em botões focados
            if (e.key === 'Enter' && e.target.matches('button, .btn, [role="button"]')) {
                e.target.click();
            }
        });
    }

    // ========================================
    // UTILITÁRIOS GERAIS
    // ========================================

    // Função para tornar elementos mais acessíveis
    makeAccessible() {
        // Adicionar roles e labels onde necessário
        document.querySelectorAll('[data-tooltip]').forEach(el => {
            if (!el.getAttribute('aria-label')) {
                el.setAttribute('aria-label', el.getAttribute('data-tooltip'));
            }
        });

        // Adicionar tabindex onde necessário
        document.querySelectorAll('.quick-action-btn, .filter-btn').forEach(el => {
            if (!el.getAttribute('tabindex')) {
                el.setAttribute('tabindex', '0');
            }
        });
    }

    // Função para detectar se é mobile
    isMobile() {
        return window.innerWidth <= 768;
    }

    // Função para smooth scroll
    smoothScrollTo(element) {
        if (element) {
            element.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
    }
}

// ========================================
// INICIALIZAÇÃO
// ========================================

// Inicializar quando DOM estiver pronto
document.addEventListener('DOMContentLoaded', () => {
    // Verificar se já existe uma instância
    if (!window.userFriendlyInterface) {
        window.userFriendlyInterface = new UserFriendlyInterface();
    }
});

// Funções globais para facilitar o uso
window.showSuccess = (message) => showFeedback(message, 'success');
window.showError = (message) => showFeedback(message, 'error');
window.showWarning = (message) => showFeedback(message, 'warning');
window.showInfo = (message) => showFeedback(message, 'info');

// Export para uso em outros arquivos
if (typeof module !== 'undefined' && module.exports) {
    module.exports = UserFriendlyInterface;
}