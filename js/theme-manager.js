/**
 * Dark Mode Theme Manager
 * Gerencia alternância de tema claro/escuro com persistência em localStorage
 */

class ThemeManager {
    constructor() {
        this.themeKey = 'sistema_chamados_theme';
        this.themeVersionKey = 'sistema_chamados_theme_version';
        this.currentThemeVersion = '2';
        this.darkModeClass = 'data-theme';
        this.prefersDark = window.matchMedia('(prefers-color-scheme: dark)');
        
        // Inicializar tema na carga da página
        this.init();
        
        // Ouvir mudanças de preferência do sistema
        this.prefersDark.addListener((e) => {
            if (!this.hasUserPreference()) {
                this.setTheme(e.matches ? 'dark' : 'light');
            }
        });
    }
    
    /**
     * Initialize theme on page load
     */
    init() {
        const savedTheme = this.getSavedTheme();
        const version = localStorage.getItem(this.themeVersionKey);

        // Migração de tema: define preto (dark) como padrão da nova fase.
        if (version !== this.currentThemeVersion) {
            this.setTheme('dark');
            localStorage.setItem(this.themeVersionKey, this.currentThemeVersion);
            return;
        }

        const theme = savedTheme || 'dark';
        this.setTheme(theme);
    }
    
    /**
     * Get saved theme from localStorage
     */
    getSavedTheme() {
        return localStorage.getItem(this.themeKey);
    }
    
    /**
     * Check if user has set a preference
     */
    hasUserPreference() {
        return localStorage.getItem(this.themeKey) !== null;
    }
    
    /**
     * Set theme (light or dark)
     */
    setTheme(theme) {
        const validTheme = theme === 'dark' ? 'dark' : 'light';
        
        if (validTheme === 'dark') {
            document.documentElement.setAttribute(this.darkModeClass, 'dark');
            document.body.classList.add('dark-mode');
        } else {
            document.documentElement.removeAttribute(this.darkModeClass);
            document.body.classList.remove('dark-mode');
        }
        
        // Salvar preferência
        localStorage.setItem(this.themeKey, validTheme);
        
        // Disparar evento customizado
        this.dispatchThemeChangeEvent(validTheme);
    }
    
    /**
     * Get current theme
     */
    getCurrentTheme() {
        return document.documentElement.getAttribute(this.darkModeClass) || 'light';
    }
    
    /**
     * Toggle between light and dark theme
     */
    toggle() {
        const currentTheme = this.getCurrentTheme();
        const newTheme = currentTheme === 'dark' ? 'light' : 'dark';
        this.setTheme(newTheme);
        return newTheme;
    }
    
    /**
     * Dispatch custom event when theme changes
     */
    dispatchThemeChangeEvent(theme) {
        const event = new CustomEvent('themechanged', {
            detail: { theme }
        });
        document.dispatchEvent(event);
    }
}

// Inicializar Theme Manager quando o DOM estiver pronto
document.addEventListener('DOMContentLoaded', () => {
    window.themeManager = new ThemeManager();
    
    // Conectar botão de toggle ao ThemeManager
    const toggleButtons = document.querySelectorAll('.theme-toggle');
    toggleButtons.forEach(button => {
        button.addEventListener('click', (e) => {
            e.preventDefault();
            const newTheme = window.themeManager.toggle();
            updateToggleButton(button, newTheme);
            
            // Feedback visual e sonoro (opcional)
            showThemeNotification(newTheme);
        });
    });
    
    // Atualizar botões após mudança de tema
    document.addEventListener('themechanged', (e) => {
        const buttons = document.querySelectorAll('.theme-toggle');
        buttons.forEach(btn => {
            updateToggleButton(btn, e.detail.theme);
        });
    });
});

/**
 * Update toggle button appearance based on current theme
 */
function updateToggleButton(button, theme) {
    if (!button) return;
    
    const icon = button.querySelector('.theme-toggle-icon');
    if (!icon) return;
    
    if (theme === 'dark') {
        icon.textContent = '☀️';
        button.title = 'Mudar para tema claro';
        button.setAttribute('aria-label', 'Mudar para tema claro');
    } else {
        icon.textContent = '🌙';
        button.title = 'Mudar para tema escuro';
        button.setAttribute('aria-label', 'Mudar para tema escuro');
    }
}

/**
 * Show notification when theme changes
 */
function showThemeNotification(theme) {
    const message = theme === 'dark' 
        ? 'Tema escuro ativado ✓' 
        : 'Tema claro ativado ✓';
    
    // Mostrar toast notification
    const toast = document.createElement('div');
    toast.className = 'toast';
    toast.style.cssText = `
        position: fixed;
        bottom: 2rem;
        right: 2rem;
        background: ${theme === 'dark' ? '#1f2937' : '#ffffff'};
        color: ${theme === 'dark' ? '#f3f4f6' : '#1f2937'};
        padding: 1rem 1.5rem;
        border-radius: 10px;
        box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1);
        z-index: 10000;
        animation: slideInRight 0.3s ease-out;
        border-left: 4px solid #6366f1;
    `;
    toast.textContent = message;
    
    document.body.appendChild(toast);
    
    // Remover após 3 segundos
    setTimeout(() => {
        toast.style.animation = 'slideOutRight 0.3s ease-out forwards';
        setTimeout(() => toast.remove(), 300);
    }, 3000);
}

/**
 * Permitir ao usuário resetar para preferência do sistema
 */
function resetToSystemPreference() {
    localStorage.removeItem('sistema_chamados_theme');
    const prefersDark = window.matchMedia('(prefers-color-scheme: dark)');
    window.themeManager.setTheme(prefersDark.matches ? 'dark' : 'light');
}

/**
 * Export para uso externo
 */
window.resetToSystemPreference = resetToSystemPreference;
