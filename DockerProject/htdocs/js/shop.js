// ショップ: 種類のタブで絞り込み、交換する数を −/＋/最大 で選ぶ
// 数を変えると、ボタンの合計メダルと「交換後の所持数」をその場で変え、メダルが足りなければボタンを押せなくする
// （JavaScript が無いときは、数の入力欄だけで交換できる。メダルの確認はサーバで行う）
(() => {
    const grid = document.getElementById('shop-grid');
    if (!grid) {
        return;
    }
    const medals = Number(document.getElementById('shop-medals')?.dataset.medals || 0);
    const fmt = (n) => n.toLocaleString('ja-JP');
    const MAX = 99;

    grid.querySelectorAll('.shop-card').forEach((card) => {
        const price = Number(card.dataset.price);
        const qty = Number(card.dataset.qty);
        const owned = Number(card.dataset.owned);
        const input = card.querySelector('input[name="count"]');
        const pay = card.querySelector('.shop-pay');
        const total = card.querySelector('.shop-total');
        const after = card.querySelector('.shop-after');
        const affordableMax = Math.max(1, Math.min(MAX, Math.floor(medals / price)));

        card.querySelectorAll('.step').forEach((b) => { b.hidden = false; });

        const update = () => {
            let n = Math.round(Number(input.value) || 1);
            n = Math.min(MAX, Math.max(1, n));
            if (String(n) !== input.value) {
                input.value = n;
            }
            const cost = price * n;
            total.textContent = fmt(cost);
            const ok = cost <= medals;
            pay.disabled = !ok;
            card.classList.toggle('is-short', !ok);
            after.hidden = false;
            after.querySelector('b').textContent = fmt(owned + qty * n);
            card.querySelector('[data-step="-1"]').disabled = n <= 1;
            card.querySelector('[data-step="1"]').disabled = n >= MAX;
        };

        card.addEventListener('click', (e) => {
            const step = e.target.closest('.step');
            if (!step) {
                return;
            }
            input.value = step.dataset.step === 'max'
                ? affordableMax
                : Number(input.value || 1) + Number(step.dataset.step);
            update();
        });
        input.addEventListener('input', () => {
            if (input.value !== '') {
                update();
            }
        });
        input.addEventListener('change', update);
        update();
    });

    // 種類のタブ（選んだタブはブラウザに覚えておく）
    const tabs = document.querySelector('.shop-tabs');
    const empty = document.getElementById('shop-empty');
    const KEY = 'shopTab';
    const apply = (value) => {
        let shown = 0;
        grid.querySelectorAll('.shop-card').forEach((card) => {
            const on = value === '' || card.dataset.tab === value;
            card.hidden = !on;
            shown += on ? 1 : 0;
        });
        tabs.querySelectorAll('.chip').forEach((c) => {
            c.classList.toggle('is-on', c.dataset.value === value);
            c.setAttribute('aria-pressed', c.dataset.value === value ? 'true' : 'false');
        });
        empty.hidden = shown > 0;
    };
    if (tabs) {
        tabs.hidden = false;
        tabs.addEventListener('click', (e) => {
            const chip = e.target.closest('.chip');
            if (chip) {
                apply(chip.dataset.value);
                localStorage.setItem(KEY, chip.dataset.value);
            }
        });
        // 交換した直後は、その商品が見えるように「すべて」から始める
        const bought = grid.querySelector('.just-bought');
        const saved = localStorage.getItem(KEY) || '';
        const start = bought && saved !== '' && bought.dataset.tab !== saved ? '' : saved;
        apply(tabs.querySelector(`.chip[data-value="${start}"]`) ? start : '');
    }
})();
