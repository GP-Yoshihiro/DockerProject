// 所持キャラ一覧: 属性・タイプで絞り込み、並べ替える
// JavaScript が無いときは道具の行を出さず、全部をレア度順に表示する
(() => {
    const tools = document.querySelector('.dex-tools');
    const grid = document.getElementById('dex-grid');
    if (!tools || !grid) return;
    tools.hidden = false;

    const cards = [...grid.querySelectorAll('.dex-card')];
    const owned = document.getElementById('dex-owned');
    const sort = document.getElementById('dex-sort');
    const count = document.getElementById('dex-count');
    const empty = document.getElementById('dex-empty');
    const filters = { attr: '', role: '' };
    const KEY = 'dexView';

    // 並べ替え: 持っているキャラを先に。同じなら元の順（レア度順）
    const num = (el, key) => Number(el.dataset[key]);
    const sorters = {
        rarity: (a, b) => num(b, 'owned') - num(a, 'owned') || num(b, 'rarity') - num(a, 'rarity') || num(a, 'order') - num(b, 'order'),
        power: (a, b) => num(b, 'power') - num(a, 'power') || num(a, 'order') - num(b, 'order'),
        level: (a, b) => num(b, 'level') - num(a, 'level') || num(b, 'rarity') - num(a, 'rarity') || num(a, 'order') - num(b, 'order'),
        name: (a, b) => a.dataset.name.localeCompare(b.dataset.name, 'ja'),
    };

    const render = () => {
        let shown = 0;
        cards.forEach((card) => {
            const ok = (!filters.attr || card.dataset.attr === filters.attr)
                && (!filters.role || card.dataset.role === filters.role)
                && (!owned.checked || card.dataset.owned === '1');
            card.hidden = !ok;
            if (ok) shown++;
        });
        [...cards].sort(sorters[sort.value] || sorters.rarity).forEach((card) => grid.appendChild(card));
        count.textContent = `${shown} 人`;
        empty.hidden = shown > 0;
        try {
            localStorage.setItem(KEY, JSON.stringify({ ...filters, owned: owned.checked, sort: sort.value }));
        } catch (e) { /* 保存できなくても動く */ }
    };

    const setChip = (group, value) => {
        filters[group.dataset.filter] = value;
        group.querySelectorAll('.chip').forEach((c) => {
            const on = c.dataset.value === value;
            c.classList.toggle('is-on', on);
            c.setAttribute('aria-pressed', on ? 'true' : 'false');
        });
    };

    tools.querySelectorAll('.dex-chips').forEach((group) => {
        group.addEventListener('click', (e) => {
            const chip = e.target.closest('.chip');
            if (!chip) return;
            setChip(group, chip.dataset.value);
            render();
        });
    });
    owned.addEventListener('change', render);
    sort.addEventListener('change', render);

    // 前回の絞り込みと並び順を戻す
    try {
        const saved = JSON.parse(localStorage.getItem(KEY) || 'null');
        if (saved) {
            tools.querySelectorAll('.dex-chips').forEach((g) => {
                const v = saved[g.dataset.filter] || '';
                if (g.querySelector(`.chip[data-value="${v}"]`)) setChip(g, v);
            });
            owned.checked = !!saved.owned;
            if (sorters[saved.sort]) sort.value = saved.sort;
        }
    } catch (e) { /* なし */ }
    tools.querySelectorAll('.dex-chips').forEach((g) => setChip(g, filters[g.dataset.filter]));
    render();
})();
