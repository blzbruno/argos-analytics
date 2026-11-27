/**
 * Funcionalidades das Modais - daisyUI
 * Helpers de UI (loading, alertas, confirmações) baseados em daisyUI + SweetAlert2
 */

// Função para bloquear a página com loading overlay
function blockPage(options = {}) {
    const defaultOptions = {
        opacity: 0.7,
        message: 'Processando...',
        overlayColor: '#000000'
    };
    
    const config = { ...defaultOptions, ...options };
    
    // Remover overlay existente se houver
    unblockPage();
    
    // Criar overlay
    const overlay = document.createElement('div');
    overlay.id = 'page-block-overlay';
    overlay.style.cssText = `
        position: fixed;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        background-color: ${config.overlayColor};
        opacity: ${config.opacity};
        z-index: 9998;
        display: flex;
        align-items: center;
        justify-content: center;
    `;
    
    // Criar spinner/loading
    const loadingContainer = document.createElement('div');
    loadingContainer.style.cssText = `
        background: white;
        padding: 20px;
        border-radius: 8px;
        display: flex;
        flex-direction: column;
        align-items: center;
        z-index: 9999;
        box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
    `;
    
    loadingContainer.innerHTML = `
        <span class="loading loading-spinner loading-lg text-primary"></span>
        <p class="mt-2 text-sm font-medium">${config.message}</p>
    `;
    
    overlay.appendChild(loadingContainer);
    document.body.appendChild(overlay);
    
    // Bloquear scroll do body
    document.body.style.overflow = 'hidden';
}

// Função para desbloquear a página
function unblockPage() {
    const overlay = document.getElementById('page-block-overlay');
    if (overlay) {
        overlay.remove();
    }
    
    // Restaurar scroll do body
    document.body.style.overflow = '';
}

// Função para validar CPF
function validarCPF(cpf) {
    cpf = cpf.replace(/[^\d]+/g, '');
    
    if (cpf.length !== 11 || /^(\d)\1+$/.test(cpf)) {
        return false;
    }
    
    let soma = 0;
    for (let i = 0; i < 9; i++) {
        soma += parseInt(cpf.charAt(i)) * (10 - i);
    }
    let resto = 11 - (soma % 11);
    if (resto === 10 || resto === 11) resto = 0;
    if (resto !== parseInt(cpf.charAt(9))) return false;
    
    soma = 0;
    for (let i = 0; i < 10; i++) {
        soma += parseInt(cpf.charAt(i)) * (11 - i);
    }
    resto = 11 - (soma % 11);
    if (resto === 10 || resto === 11) resto = 0;
    if (resto !== parseInt(cpf.charAt(10))) return false;
    
    return true;
}

// Função para validar CNPJ
function validarCNPJ(cnpj) {
    cnpj = cnpj.replace(/[^\d]+/g, '');
    
    if (cnpj.length !== 14 || /^(\d)\1+$/.test(cnpj)) {
        return false;
    }
    
    let tamanho = cnpj.length - 2;
    let numeros = cnpj.substring(0, tamanho);
    let digitos = cnpj.substring(tamanho);
    let soma = 0;
    let pos = tamanho - 7;
    
    for (let i = tamanho; i >= 1; i--) {
        soma += numeros.charAt(tamanho - i) * pos--;
        if (pos < 2) pos = 9;
    }
    
    let resultado = soma % 11 < 2 ? 0 : 11 - soma % 11;
    if (resultado != digitos.charAt(0)) return false;
    
    tamanho = tamanho + 1;
    numeros = cnpj.substring(0, tamanho);
    soma = 0;
    pos = tamanho - 7;
    
    for (let i = tamanho; i >= 1; i--) {
        soma += numeros.charAt(tamanho - i) * pos--;
        if (pos < 2) pos = 9;
    }
    
    resultado = soma % 11 < 2 ? 0 : 11 - soma % 11;
    if (resultado != digitos.charAt(1)) return false;
    
    return true;
}

// Função para aplicar máscara de CPF/CNPJ
function aplicarMascaraDocumento(input) {
    let valor = input.value.replace(/\D/g, '');
    
    if (valor.length <= 11) {
        // Máscara CPF: 000.000.000-00
        valor = valor.replace(/(\d{3})(\d)/, '$1.$2');
        valor = valor.replace(/(\d{3})(\d)/, '$1.$2');
        valor = valor.replace(/(\d{3})(\d{1,2})$/, '$1-$2');
    } else {
        // Máscara CNPJ: 00.000.000/0000-00
        valor = valor.replace(/^(\d{2})(\d)/, '$1.$2');
        valor = valor.replace(/^(\d{2})\.(\d{3})(\d)/, '$1.$2.$3');
        valor = valor.replace(/\.(\d{3})(\d)/, '.$1/$2');
        valor = valor.replace(/(\d{4})(\d)/, '$1-$2');
    }
    
    input.value = valor;
}

// Função para validar documento (CPF ou CNPJ)
function validarDocumento(documento) {
    const numeroLimpo = documento.replace(/\D/g, '');
    
    if (numeroLimpo.length === 11) {
        return validarCPF(numeroLimpo);
    } else if (numeroLimpo.length === 14) {
        return validarCNPJ(numeroLimpo);
    }
    
    return false;
}

// Função para mostrar notificação toast
function showToast(message, type = 'info') {
    // Usar toastr se estiver disponível
    if (typeof toastr !== 'undefined') {
        toastr[type](message);
        return;
    }
    
    // Fallback para alert simples
    alert(message);
}

// Função para requisição AJAX com fetch
async function makeAjaxRequest(url, options = {}) {
    const defaultOptions = {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
        }
    };
    
    const config = { ...defaultOptions, ...options };
    
    try {
        const response = await fetch(url, config);
        
        if (!response.ok) {
            throw new Error(`HTTP error! status: ${response.status}`);
        }
        
        const data = await response.json();
        return { success: true, data };
    } catch (error) {
        console.error('Erro na requisição:', error);
        return { 
            success: false, 
            error: error.message || 'Erro na requisição' 
        };
    }
}

// Função para fechar modal pelo ID
function closeModal(modalId) {
    const modal = document.getElementById(modalId);
    if (modal && modal.close) {
        modal.close();
    }
}

// Função para abrir modal pelo ID
function openModal(modalId) {
    const modal = document.getElementById(modalId);
    if (modal && modal.showModal) {
        modal.showModal();
    }
}

// Função para adicionar loading a um botão
function setButtonLoading(button, loading = true, originalText = null) {
    if (loading) {
        button.disabled = true;
        button.dataset.originalText = button.innerHTML;
        button.innerHTML = '<span class="loading loading-spinner loading-sm"></span> Enviando...';
    } else {
        button.disabled = false;
        button.innerHTML = originalText || button.dataset.originalText || button.innerHTML;
    }
}

// Função para validar email
function validarEmail(email) {
    const regex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
    return regex.test(email);
}

// Função para validar senha forte
function validarSenhaForte(senha) {
    const temMinimo8 = senha.length >= 8;
    const temMaiuscula = /[A-Z]/.test(senha);
    const temMinuscula = /[a-z]/.test(senha);
    const temNumero = /\d/.test(senha);
    const temEspecial = /[!@#$%^&*(),.?":{}|<>]/.test(senha);
    
    return {
        valida: temMinimo8 && temMaiuscula && temMinuscula && temNumero,
        critérios: {
            tamanho: temMinimo8,
            maiuscula: temMaiuscula,
            minuscula: temMinuscula,
            numero: temNumero,
            especial: temEspecial
        }
    };
}

// Inicialização quando o DOM estiver pronto
document.addEventListener('DOMContentLoaded', function() {
    console.log('Modals.js carregado - funcionalidades das modais daisyUI disponíveis');
    
    // Adicionar listeners globais se necessário
    
    // Fechar modais com ESC (exceto as que não podem ser fechadas)
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            // Verificar se a modal pode ser fechada (não tem data-backdrop="static")
            const openModals = document.querySelectorAll('dialog[open]');
            openModals.forEach(modal => {
                if (!modal.dataset.backdrop || modal.dataset.backdrop !== 'static') {
                    modal.close();
                }
            });
        }
    });
});

// Exportar funções para uso global
window.ModalUtils = {
    blockPage,
    unblockPage,
    validarDocumento,
    aplicarMascaraDocumento,
    showToast,
    makeAjaxRequest,
    closeModal,
    openModal,
    setButtonLoading,
    validarEmail,
    validarSenhaForte
}; 