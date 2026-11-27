/**
 * Tooltip explicativo robusto — usado em vários dashboards de tracking (KPIs, títulos de
 * seção, cards gerados dinamicamente) pra explicar como cada número é calculado.
 *
 * Por que não usar o componente "tooltip" nativo do daisyUI (data-tip + ::before): ele é
 * posicionado com `position: absolute` relativo ao elemento pai, e qualquer ancestral com
 * `overflow: hidden/auto/scroll` entre o tooltip e a borda da tela CORTA a parte que
 * ultrapassa esse ancestral — foi exatamente o que aconteceu dentro de `.stats` do daisyUI
 * (usa overflow-x: auto pra permitir scroll horizontal em telas pequenas), cortando o texto
 * explicativo mais longo que os KPIs precisam.
 *
 * Esta implementação injeta UM único popup no <body> (fora de qualquer container com
 * overflow) e o posiciona com `position: fixed` + coordenadas calculadas via
 * getBoundingClientRect() no hover/toque do elemento gatilho — escapa de qualquer clipping
 * de ancestral, não importa o quão aninhado o gatilho esteja.
 *
 * Uso: marque o elemento gatilho (normalmente um ícone `circle-help`) com a classe
 * `js-tooltip-help` e o atributo `data-tip="texto explicativo"`. Funciona também em
 * elementos inseridos dinamicamente depois (ex: cards de insight via jQuery.append) —
 * a detecção é via delegação de evento no document, não precisa re-registrar nada.
 */
(function () {
    function iniciar() {
        var popup = document.getElementById('js-tooltip-popup');
        if (!popup) {
            popup = document.createElement('div');
            popup.id = 'js-tooltip-popup';
            document.body.appendChild(popup);
        }

        function posicionar(el) {
            popup.textContent = el.getAttribute('data-tip') || '';
            popup.classList.add('show');

            var rect = el.getBoundingClientRect();
            var popupRect = popup.getBoundingClientRect();

            var left = rect.left + rect.width / 2 - popupRect.width / 2;
            left = Math.max(8, Math.min(left, window.innerWidth - popupRect.width - 8));

            var top = rect.top - popupRect.height - 8;
            if (top < 8) { top = rect.bottom + 8; }

            popup.style.left = left + 'px';
            popup.style.top = top + 'px';
        }

        function esconder() {
            popup.classList.remove('show');
        }

        document.addEventListener('mouseover', function (e) {
            var el = e.target.closest('.js-tooltip-help');
            if (el) { posicionar(el); }
        });

        document.addEventListener('mouseout', function (e) {
            var el = e.target.closest('.js-tooltip-help');
            if (el) { esconder(); }
        });

        // Mobile/touch: não há hover — alterna mostrar/esconder ao tocar, e fecha se tocar
        // fora do gatilho e do próprio popup.
        document.addEventListener('click', function (e) {
            var el = e.target.closest('.js-tooltip-help');
            if (el) {
                if (popup.classList.contains('show') && popup.dataset.alvo === (el.dataset.tip || '')) {
                    esconder();
                } else {
                    popup.dataset.alvo = el.getAttribute('data-tip') || '';
                    posicionar(el);
                }
                return;
            }
            if (!e.target.closest('#js-tooltip-popup')) { esconder(); }
        });

        // Reposiciona (ou esconde) se a página rolar/redimensionar com o tooltip aberto,
        // pra nunca deixar o popup "grudado" numa posição que não corresponde mais ao
        // gatilho.
        window.addEventListener('scroll', esconder, true);
        window.addEventListener('resize', esconder);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', iniciar);
    } else {
        iniciar();
    }
})();
