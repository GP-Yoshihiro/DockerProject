// 図鑑（所持キャラ一覧・音動機一覧）: ボタンで絞り込み、並べ替える
//   <div class="dex-chips" data-filter="attr"> のボタンを押すと、カードの data-attr で絞り込む
//   「所持のみ」はカードの data-owned、並べ替えは data-rarity / data-power / data-level / data-name を使う
// 選んだ条件はブラウザに保存する（#dex-grid の data-key ごと）
// JavaScript が無いときは道具の行を出さず、全部をレア度順に表示する
(() => {
    const tools = document.querySelector('.dex-tools');
    const grid = document.getElementById('dex-grid');
    if (!tools || !grid) return;
    tools.hidden = false;

    const cards = [...grid.querySelectorAll('.dex-card')];
    const groups = [...tools.querySelectorAll('.dex-chips')];
    const owned = document.getElementById('dex-owned');
    const sort = document.getElementById('dex-sort');
    const count = document.getElementById('dex-count');
    const empty = document.getElementById('dex-empty');
    const unit = grid.dataset.unit || '';
    const KEY = grid.dataset.key || 'dexView';
    const filters = {};
    groups.forEach((g) => { filters[g.dataset.filter] = ''; });

    // 並べ替え: 同じなら元の順（レア度順）
    const num = (el, key) => Number(el.dataset[key] || 0);
    const byOrder = (a, b) => num(a, 'order') - num(b, 'order');
    const sorters = {
        rarity: (a, b) => num(b, 'owned') - num(a, 'owned') || num(b, 'rarity') - num(a, 'rarity') || byOrder(a, b),
        power: (a, b) => num(b, 'power') - num(a, 'power') || byOrder(a, b),
        level: (a, b) => num(b, 'level') - num(a, 'level') || num(b, 'rarity') - num(a, 'rarity') || byOrder(a, b),
        name: (a, b) => a.dataset.name.localeCompare(b.dataset.name, 'ja'),
    };

    const render = () => {
        let shown = 0;
        cards.forEach((card) => {
            const ok = Object.entries(filters).every(([k, v]) => !v || card.dataset[k] === v)
                && (!owned || !owned.checked || card.dataset.owned === '1');
            card.hidden = !ok;
            if (ok) shown++;
        });
        [...cards].sort(sorters[sort.value] || sorters.rarity).forEach((card) => grid.appendChild(card));
        count.textContent = `${shown} ${unit}`.trim();
        empty.hidden = shown > 0;
        try {
            localStorage.setItem(KEY, JSON.stringify({ ...filters, owned: owned ? owned.checked : false, sort: sort.value }));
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

    groups.forEach((group) => {
        group.addEventListener('click', (e) => {
            const chip = e.target.closest('.chip');
            if (!chip) return;
            setChip(group, chip.dataset.value);
            render();
        });
    });
    if (owned) owned.addEventListener('change', render);
    sort.addEventListener('change', render);

    // 前回の条件を戻す
    try {
        const saved = JSON.parse(localStorage.getItem(KEY) || 'null');
        if (saved) {
            groups.forEach((g) => {
                const v = saved[g.dataset.filter] || '';
                if ([...g.querySelectorAll('.chip')].some((c) => c.dataset.value === v)) filters[g.dataset.filter] = v;
            });
            if (owned) owned.checked = !!saved.owned;
            if (sorters[saved.sort] && [...sort.options].some((o) => o.value === saved.sort)) sort.value = saved.sort;
        }
    } catch (e) { /* なし */ }
    groups.forEach((g) => setChip(g, filters[g.dataset.filter]));
    render();
})();
