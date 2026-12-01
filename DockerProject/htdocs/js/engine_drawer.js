// キャラ詳細: 音動機の選択ウィンドウ（右からスライドして開く）
//   「音動機を装備/変更」→ ウィンドウが開く → 音動機（アイコンと名前）をクリック → 「装備する」で装備
// JavaScript が無いときも、#engine-drawer へのリンク（:target）で開き、ラジオボタンで選んで装備できる
(function () {
    'use strict';
    const drawer = document.getElementById('engine-drawer');
    if (!drawer) {
        return;
    }
    const backdrop = document.getElementById('engine-drawer-backdrop');
    const opener = document.getElementById('open-engine-drawer');
    const form = document.getElementById('engine-drawer-form');
    const button = document.getElementById('engine-drawer-equip');
    const selectedText = document.getElementById('engine-drawer-selected');

    function open() {
        drawer.classList.add('open');
        backdrop.hidden = false;
        requestAnimationFrame(() => backdrop.classList.add('show'));
        document.body.classList.add('drawer-open');
        drawer.focus();
    }

    function close() {
        drawer.classList.remove('open');
        backdrop.classList.remove('show');
        document.body.classList.remove('drawer-open');
        setTimeout(() => { backdrop.hidden = true; }, 250);
        if (location.hash === '#engine-drawer') {
            history.replaceState(null, '', location.pathname + location.search);
        }
        if (opener) {
            opener.focus();
        }
    }

    if (opener) {
        opener.addEventListener('click', e => {
            e.preventDefault();
            open();
        });
    }
    drawer.querySelectorAll('[data-drawer-close]').forEach(el => el.addEventListener('click', e => {
        e.preventDefault();
        close();
    }));
    backdrop.addEventListener('click', close);
    document.addEventListener('keydown', e => {
        if (e.key === 'Escape' && drawer.classList.contains('open')) {
            close();
        }
    });
    // URL に #engine-drawer が付いていたら（JavaScript なしで開いた状態の再読み込みなど）開いておく
    if (location.hash === '#engine-drawer') {
        open();
    }

    if (!form) {
        return;
    }
    // 選ぶまでは「装備する」を押せない
    button.disabled = true;
    form.addEventListener('change', e => {
        if (e.target.name !== 'user_engine_id') {
            return;
        }
        form.querySelectorAll('.engine-option').forEach(o => o.classList.remove('selected'));
        const option = e.target.closest('.engine-option');
        option.classList.add('selected');
        const other = option.dataset.other;
        selectedText.textContent = `${option.dataset.name}（${option.dataset.effect}）`
            + (other ? ` ※${other}から外して付け替えます` : '');
        button.disabled = false;
    });
})();
