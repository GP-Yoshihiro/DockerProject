// 対戦: 上で選んだ出撃チームを、全部の相手のフォーム・戦力の比較・形勢・「YOU」のアイコンに反映する
// 選んだチームはブラウザに覚えておく。JavaScript が無いときは、相手ごとの選択欄でチームを選ぶ
(() => {
    const radios = [...document.querySelectorAll('input[name="pick_team"]')];
    if (!radios.length) {
        return;
    }
    document.body.classList.add('pvp-js');
    const KEY = 'pvpTeam';
    const fmt = (n) => n.toLocaleString('ja-JP');
    const verdict = (mine, theirs) => {
        const ratio = theirs > 0 ? mine / theirs : 2;
        if (ratio >= 1.15) {
            return ['adv', '優勢'];
        }
        if (ratio <= 0.87) {
            return ['dis', '劣勢'];
        }
        return ['even', '互角'];
    };

    const apply = (radio) => {
        const teamId = radio.value;
        const mine = Number(radio.dataset.power);
        const icons = document.getElementById('team-icons-' + teamId)?.innerHTML ?? '';
        document.querySelectorAll('.vs-card').forEach((card) => {
            const theirs = Number(card.dataset.rivalPower);
            card.querySelector('select[name="team_id"]').value = teamId;
            card.querySelector('.pc-mine').textContent = fmt(mine);
            card.querySelector('.pc-bar span').style.width = Math.round(mine / Math.max(1, mine + theirs) * 100) + '%';
            const [cls, label] = verdict(mine, theirs);
            const v = card.querySelector('.vs-verdict');
            v.className = 'vs-verdict v-' + cls;
            v.textContent = label;
            const mineIcons = card.querySelector('.vs-mine-icons');
            mineIcons.innerHTML = icons;
            mineIcons.classList.remove('swap');
            void mineIcons.offsetWidth; // アニメーションをやり直す
            mineIcons.classList.add('swap');
        });
    };

    radios.forEach((r) => r.addEventListener('change', () => {
        apply(r);
        localStorage.setItem(KEY, r.value);
    }));
    const saved = radios.find((r) => r.value === localStorage.getItem(KEY) && !r.disabled);
    if (saved) {
        saved.checked = true;
        apply(saved);
    }
})();
