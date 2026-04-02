// Sistema de Notificações em Tempo Real com AJAX + Toast
// Atualiza notificações a cada 5 segundos e mostra alertas visuais

class NotificacaoRealtime {
    constructor(prestadorId) {
        this.prestadorId = prestadorId;
        this.ultimasNotificacoes = [];
        this.intervalo = 5000; // 5 segundos
        this.iniciar();
    }

    // Iniciar polling de notificações
    iniciar() {
        console.log('🔔 Sistema de notificações em tempo real iniciado');
        this.buscarNotificacoes();
        setInterval(() => this.buscarNotificacoes(), this.intervalo);
    }

    // Buscar notificações via API
    buscarNotificacoes() {
        fetch(`api_notificacoes.php?prestador_id=${this.prestadorId}`, {
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
            .then(response => response.json())
            .then(data => {
                if (data.status === 'ok') {
                    this.processarNotificacoes(data.notificacoes);
                }
            })
            .catch(error => console.error('Erro ao buscar notificações:', error));
    }

    // Processar notificações recebidas
    processarNotificacoes(novasNotificacoes) {
        // Verificar se há novas notificações comparando com as anteriores
        novasNotificacoes.forEach(notif => {
            const jaExistia = this.ultimasNotificacoes.some(n => n.id === notif.id);
            
            if (!jaExistia) {
                // É uma notificação nova!
                this.mostrarToast(notif);
                this.reproduzirSom();
            }
        });

        this.ultimasNotificacoes = novasNotificacoes;
        this.atualizarBadge(novasNotificacoes.length);
    }

    // Mostrar notificação em Toast
    mostrarToast(notif) {
        const toast = document.createElement('div');
        toast.className = 'toast-notification';
        toast.innerHTML = `
            <div class="toast-content">
                <span class="toast-icon">🔔</span>
                <div class="toast-text">
                    <strong>${notif.titulo}</strong>
                    <p style="margin: 5px 0 0 0; font-size: 12px; opacity: 0.8;">${notif.categoria}</p>
                </div>
                <span class="toast-close">&times;</span>
            </div>
        `;

        document.body.appendChild(toast);

        // Animar entrada
        setTimeout(() => toast.classList.add('show'), 10);

        // Remover após 5 segundos
        setTimeout(() => {
            toast.classList.remove('show');
            setTimeout(() => toast.remove(), 300);
        }, 5000);

        // Fechar ao clicar no X
        toast.querySelector('.toast-close').addEventListener('click', () => {
            toast.classList.remove('show');
            setTimeout(() => toast.remove(), 300);
        });

        // Recarregar a página ao clicar no toast
        toast.querySelector('.toast-content').addEventListener('click', () => {
            location.reload();
        });
    }

    // Atualizar badge de notificações
    atualizarBadge(total) {
        const badge = document.querySelector('.notif-badge');
        if (badge) {
            badge.textContent = total;
            badge.style.display = total > 0 ? 'block' : 'none';
        }
    }

    // Reproduzir som de notificação
    reproduzirSom() {
        // Criar som simples com Web Audio API
        try {
            const audioContext = new (window.AudioContext || window.webkitAudioContext)();
            const oscilador = audioContext.createOscillator();
            const gainNode = audioContext.createGain();

            oscilador.connect(gainNode);
            gainNode.connect(audioContext.destination);

            oscilador.frequency.value = 800;
            gainNode.gain.setValueAtTime(0.3, audioContext.currentTime);
            gainNode.gain.exponentialRampToValueAtTime(0.01, audioContext.currentTime + 0.5);

            oscilador.start(audioContext.currentTime);
            oscilador.stop(audioContext.currentTime + 0.5);
        } catch (e) {
            console.log('Som de notificação não disponível');
        }
    }
}

// Inicializar quando document estiver pronto
document.addEventListener('DOMContentLoaded', () => {
    const prestadorIdElement = document.querySelector('[data-prestador-id]');
    if (prestadorIdElement) {
        const prestadorId = prestadorIdElement.dataset.prestadorId;
        new NotificacaoRealtime(prestadorId);
    }
});
