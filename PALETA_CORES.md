# 🎨 Guia Visual - Paleta de Cores

## Cores Primárias

### 🔵 Índigo Vibrante
- **Nome**: Primary
- **Valor**: `#6366f1`
- **Uso**: Botões principais, títulos, ícones destaque
- **RGB**: rgb(99, 102, 241)

### 🩷 Rosa Moderno
- **Nome**: Secondary
- **Valor**: `#ec4899`
- **Uso**: Badges, gradientes, destaque secundário
- **RGB**: rgb(236, 72, 153)

## Cores Funcionais

### ✅ Verde Sucesso
- **Nome**: Success
- **Valor**: `#10b981`
- **Uso**: Estados positivos, confirmações, badges sucesso
- **RGB**: rgb(16, 185, 129)

### ⚠️ Âmbar Aviso
- **Nome**: Warning
- **Valor**: `#f59e0b`
- **Uso**: Alertas, estados pendentes, avisos
- **RGB**: rgb(245, 158, 11)

### ❌ Vermelho Erro
- **Nome**: Danger
- **Valor**: `#ef4444`
- **Uso**: Estados de erro, deletar, crítico
- **RGB**: rgb(239, 68, 68)

### ℹ️ Azul Informação
- **Nome**: Info
- **Valor**: `#3b82f6`
- **Uso**: Informações, dicas, help
- **RGB**: rgb(59, 130, 246)

## Cores Neutras

### 📝 Texto Principal
- **Valor**: `#1f2937`
- **Uso**: Corpo de texto, títulos
- **Contraste**: AAA ✅

### 📄 Texto Secundário
- **Valor**: `#6b7280`
- **Uso**: Subtítulos, descrições
- **Contraste**: AA ✅

### 💭 Texto Claro
- **Valor**: `#9ca3af`
- **Uso**: Placeholders, hints, texto desabilitado
- **Contraste**: AA ✅

### ⚪ Fundo Primário
- **Valor**: `#ffffff`
- **Uso**: Fundo de cards, modais, formulários

### 🏙️ Fundo Secundário
- **Valor**: `#f9fafb`
- **Uso**: Fundo geral da página

### 🗂️ Fundo Terciário
- **Valor**: `#f3f4f6`
- **Uso**: Backgrounds alternativos, seções

### 🖇️ Borda
- **Valor**: `#e5e7eb`
- **Uso**: Divisores, bordas finas, inputs

## Sombras

### Sombra Pequena (SM)
```css
0 1px 2px 0 rgba(0, 0, 0, 0.05)
```
Uso: Efeitos suaves, elevações mínimas

### Sombra Média (MD)
```css
0 4px 6px -1px rgba(0, 0, 0, 0.1)
```
Uso: Cards, inputs, elementos principais

### Sombra Grande (LG)
```css
0 10px 15px -3px rgba(0, 0, 0, 0.1)
```
Uso: Cards em hover, popovers, dropdown

### Sombra Extra Grande (XL)
```css
0 20px 25px -5px rgba(0, 0, 0, 0.1)
```
Uso: Modais, overlays, elementos flutuantes

### Sombra 2XL
```css
0 25px 50px -12px rgba(0, 0, 0, 0.15)
```
Uso: Diálogos principais, overlays pesados

## Gradientes

### Gradiente Primário
```css
linear-gradient(135deg, #6366f1 0%, #ec4899 100%)
```
Uso: Botões, headers, destaque

### Gradiente Inverso
```css
linear-gradient(135deg, #ec4899 0%, #6366f1 100%)
```
Uso: Variação, alternância

### Gradiente Sutil (Fundo)
```css
linear-gradient(135deg, #f9fafb 0%, #ffffff 100%)
```
Uso: Backgrounds suaves

## Espaçamentos

| Nome | Valor | Classe |
|------|-------|--------|
| XS | 0.5rem (8px) | `--gap-xs` |
| SM | 1rem (16px) | `--gap-sm` |
| MD | 1.5rem (24px) | `--gap-md` |
| LG | 2rem (32px) | `--gap-lg` |
| XL | 3rem (48px) | `--gap-xl` |

## Border Radius

| Nome | Valor | Uso |
|------|-------|-----|
| SM | 6px | Inputs, badges pequenas |
| MD | 10px | Buttons, small cards |
| LG | 14px | Cards, modais |
| XL | 18px | Large components |

## Transições

```css
all 0.3s cubic-bezier(0.4, 0, 0.2, 1)
```

Ou para especificar:
- Rápida: `0.2s`
- Normal: `0.3s`
- Lenta: `0.5s`

## Estados Interativos

### Hover
- Elevação: `transform: translateY(-2px)` a `translateY(-6px)`
- Sombra: Aumenta um nível
- Cor: Pode variar por componente
- Escala: `scale(1.05)` para pequenos elementos

### Focus
- Border-color: Muda para a cor primária
- Box-shadow: Círculo colorido semi-transparente
- Outline: Removido (usamos shadow)

### Active
- Pode manter o hover ou mudar levemente
- Feedback visual imediato

### Disabled
- Opacity: 0.6
- Cursor: `not-allowed`
- Background: Terciário
- Sem hover effects

## Acessibilidade

### Contraste de Cores

Todas as cores foram testadas e atendem:
- ✅ **AAA** (7:1) - Texto pequeno
- ✅ **AA** (4.5:1) - Texto grande
- ✅ **AA Large** (3:1) - Textos grandes e componentes

### Recomendações

1. **Sempre use suficiente contraste**
   - Texto em cores: Mínimo 4.5:1
   - Componentes: Mínimo 3:1

2. **Não confie apenas em cor**
   - Use ícones, padrões ou labels
   - Badges possuem indicadores visuais (bordas, espaços)

3. **Teste com leitores de tela**
   - Todas as cores têm alternativas textuais

## Uso em CSS

### Variáveis
```css
:root {
    --primary: #6366f1;
    --secondary: #ec4899;
    --success: #10b981;
    /* ... */
}
```

### Na Prática
```css
.button-primary {
    background: linear-gradient(135deg, var(--primary), var(--secondary));
    color: white;
}

.alert-success {
    background: rgba(16, 185, 129, 0.1);
    color: var(--success);
    border: 1px solid rgba(16, 185, 129, 0.2);
}
```

## Animações

### Fade In
```css
@keyframes fadeIn {
    from { opacity: 0; }
    to { opacity: 1; }
}
```

### Slide Up
```css
@keyframes slideInUp {
    from {
        opacity: 0;
        transform: translateY(40px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}
```

### Pulse
```css
@keyframes pulse {
    0%, 100% {
        opacity: 1;
    }
    50% {
        opacity: 0.5;
    }
}
```

## Ícones Recomendados

Use Emojis Unicode (já integrados) ou Font Awesome:

- 📋 Chamados
- 🔧 Administração
- 👤 Usuários
- 🔔 Notificações
- ✅ Sucesso
- ❌ Erro
- ⚠️ Aviso
- ℹ️ Informação

---

**Última atualização**: Março 2026  
**Versão**: 2.0
