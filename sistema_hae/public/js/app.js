document.addEventListener('DOMContentLoaded', () => {
    const sidebar = document.getElementById('appSidebar');
    const menuButton = document.getElementById('menuButton');
    const overlay = document.getElementById('sidebarOverlay');

    const smallMenu = window.matchMedia('(max-width: 900px)');
    const setSidebarOpen = (open) => {
        sidebar?.classList.toggle('is-open', open);
        overlay?.classList.toggle('is-open', open);
        if (sidebar) sidebar.inert = smallMenu.matches && !open;
        menuButton?.setAttribute('aria-expanded', String(open));
    };

    setSidebarOpen(false);
    smallMenu.addEventListener('change', () => setSidebarOpen(false));
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && sidebar?.classList.contains('is-open')) {
            setSidebarOpen(false);
            menuButton?.focus();
        }
    });
    menuButton?.addEventListener('click', () => {
        const open = !sidebar?.classList.contains('is-open');
        setSidebarOpen(open);
        if (open) sidebar?.querySelector('a')?.focus();
    });
    overlay?.addEventListener('click', () => { setSidebarOpen(false); menuButton?.focus(); });

    const haeSearch = document.getElementById('pesquisaHae');
    haeSearch?.addEventListener('input', () => {
        const term = haeSearch.value.toLocaleLowerCase('pt-BR').trim();

        let total = 0;
        document.querySelectorAll('[data-status-column]').forEach((column) => {
            const cards = [...column.querySelectorAll('[data-hae-item]')];
            let visible = 0;
            cards.forEach((card) => {
                card.hidden = !card.textContent.toLocaleLowerCase('pt-BR').includes(term);
                if (!card.hidden) visible++;
            });
            column.querySelector('[data-count]').textContent = String(visible);
            column.querySelector('[data-filter-empty]').hidden = !term || visible > 0 || !cards.length;
            total += visible;
        });
        const result = document.getElementById('resultadoBusca');
        result.hidden = !term;
        result.textContent = total ? `${total} HAE(s) encontrada(s).` : 'Nenhuma HAE encontrada.';
    });

    const userSearch = document.getElementById('buscarUsuario');
    userSearch?.addEventListener('input', () => {
        const term = userSearch.value.toLocaleLowerCase('pt-BR').trim();

        let visible = 0;
        document.querySelectorAll('[data-user-chip]').forEach((item) => {
            item.hidden = term !== ''
                && !item.textContent.toLocaleLowerCase('pt-BR').includes(term);
            if (!item.hidden) visible++;
        });
        const result = document.getElementById('resultadoDiretorio');
        result.hidden = !term;
        result.textContent = visible ? `${visible} pessoa(s) encontrada(s).` : 'Nenhuma pessoa encontrada.';
    });

    document.querySelectorAll('form[data-confirm]').forEach((form) => {
        form.addEventListener('submit', (event) => {
            if (!window.confirm(form.dataset.confirm)) {
                event.preventDefault();
            }
        });
    });

    document.querySelectorAll('form[method="POST" i]').forEach((form) => {
        form.addEventListener('submit', (event) => {
            if (form.getAttribute('aria-busy') === 'true') {
                event.preventDefault();
                return;
            }
            if (event.defaultPrevented) return;
            form.setAttribute('aria-busy', 'true');
            const feedback = document.createElement('p');
            feedback.className = 'form-feedback';
            feedback.setAttribute('role', 'status');
            feedback.textContent = 'Enviando…';
            form.append(feedback);
        });
    });
    window.addEventListener('pageshow', () => {
        document.querySelectorAll('form[aria-busy]').forEach((form) => {
            form.removeAttribute('aria-busy');
            form.querySelector('.form-feedback')?.remove();
        });
    });

    const tipoHae = document.getElementById('tipo_hae_id');
    const subtipoHae = document.getElementById('subtipo_hae_id');

    const filtrarSubtipos = (manterSelecao = false) => {
        if (!tipoHae || !subtipoHae) {
            return;
        }

        const tipoSelecionado = tipoHae.value;
        const subtipoSelecionado = subtipoHae.value;
        let selecaoContinuaValida = false;
        let possuiSubtipos = false;

        subtipoHae.querySelectorAll('option[data-tipo-hae]').forEach((option) => {
            const pertenceAoTipo = option.dataset.tipoHae === tipoSelecionado;
            option.disabled = !pertenceAoTipo;
            option.hidden = !pertenceAoTipo;
            possuiSubtipos ||= pertenceAoTipo;

            if (pertenceAoTipo && option.value === subtipoSelecionado) {
                selecaoContinuaValida = true;
            }
        });

        if (!manterSelecao || !selecaoContinuaValida) {
            subtipoHae.value = selecaoContinuaValida ? subtipoSelecionado : '';
        }

        const opcaoInicial = subtipoHae.querySelector('option:not([data-tipo-hae])');
        if (opcaoInicial) {
            opcaoInicial.textContent = tipoSelecionado === ''
                ? 'Selecione primeiro o tipo'
                : possuiSubtipos
                    ? 'Selecione um subtipo'
                    : 'Este tipo não possui subtipo';
        }

        subtipoHae.required = possuiSubtipos;
        subtipoHae.disabled = tipoSelecionado === '' || !possuiSubtipos;
    };

    filtrarSubtipos(true);
    tipoHae?.addEventListener('change', () => filtrarSubtipos());
});
