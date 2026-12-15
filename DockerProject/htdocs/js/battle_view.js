// バトルの演出（サーバで計算済みのバトルログを再生する）
//
// ログ（#battle-data の JSON）:
//   units:  登場するユニット（味方・敵。敵は wave 番号つき）
//   events: { t: 'wave' | 'turn' | 'action' | 'expire' | 'end', ... } の配列
// 勝敗・報酬はサーバで決まっているので、ここでは見せ方だけを担当する
//
// 演出の流れ
//   開始の文字（作戦開始 / 対戦開始）→ ターンごとに行動
//     スキル: 帯のカットイン（立ち絵とスキル名）→ 踏み込み → 斬撃・ダメージ数字・HP バーの減り
//     弱点: 数字が大きく金色になり、画面が揺れる
//     撃破: 「撃破」のスタンプを押して、ユニットが沈む
//   ウェーブ: 帯の文字 → 敵が入れ替わる
//   決着: 大きな文字（★の数も）→ 結果パネルの報酬が1つずつ出る
(function () {
    'use strict';

    const dataEl = document.getElementById('battle-data');
    if (!dataEl) {
        return;
    }
    const log = JSON.parse(dataEl.textContent);

    const el = {
        battle: document.getElementById('battle'),
        allies: document.getElementById('battle-allies'),
        enemies: document.getElementById('battle-enemies'),
        banner: document.getElementById('battle-banner'),
        wave: document.getElementById('battle-wave'),
        turn: document.getElementById('battle-turn'),
        log: document.getElementById('battle-log'),
        result: document.getElementById('battle-result'),
        skip: document.getElementById('battle-skip'),
        cutin: document.getElementById('battle-cutin'),
        splash: document.getElementById('battle-splash'),
    };

    const ATTR = { ether: 'エーテル', fire: '炎', ice: '氷', physical: '物理', electric: '電気' };
    const ROLE = { attacker: 'アタッカー', tank: 'タンク', healer: 'ヒーラー', support: 'サポート' };
    const STATUS = {
        atk_up: { short: '攻↑', name: '攻撃アップ' },
        def_down: { short: '防↓', name: '防御ダウン' },
        taunt: { short: '挑発', name: '挑発' },
    };
    const RESULT_LABEL = { win: '勝利', lose: '敗北', draw: '引き分け' };
    const waves = Math.max(1, ...log.units.filter(u => u.wave).map(u => u.wave));

    // 再生中の状態
    const units = {};      // uid => { data, hp, node, status: {} }
    const SPEED_KEY = 'battleSpeed';
    let speed = Number(localStorage.getItem(SPEED_KEY)) || 1;
    let skipping = false;

    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const sleep = ms => (skipping ? Promise.resolve() : new Promise(r => setTimeout(r, ms / speed)));

    // クラスを付け直して CSS アニメーションを最初からやり直す
    function replay(node, className) {
        node.classList.remove(className);
        void node.offsetWidth;
        node.classList.add(className);
    }

    // ---- ユニットの表示 ----

    function createUnitNode(u) {
        const node = document.createElement('div');
        node.className = `unit unit-${u.side}`;
        node.dataset.uid = u.uid;

        const portrait = document.createElement('div');
        portrait.className = 'unit-portrait';
        const img = document.createElement('img');
        img.src = u.image;
        img.alt = '';
        portrait.appendChild(img);
        if (u.attribute) {
            portrait.appendChild(tag(`unit-attr attr-badge attr-${u.attribute}`, ATTR[u.attribute]));
        }
        node.appendChild(portrait);

        const name = document.createElement('div');
        name.className = 'unit-name';
        name.textContent = u.name;
        if (u.level) {
            const lv = document.createElement('small');
            lv.textContent = ` Lv${u.level}`;
            name.appendChild(lv);
        }
        node.appendChild(name);

        const tags = document.createElement('div');
        tags.className = 'unit-tags';
        if (u.role) {
            tags.appendChild(tag('role-badge', ROLE[u.role]));
        }
        if (u.weakness) {
            tags.appendChild(tag(`attr-badge attr-${u.weakness}`, `弱:${ATTR[u.weakness]}`));
        }
        if (u.resistance) {
            tags.appendChild(tag('attr-badge resist', `耐:${ATTR[u.resistance]}`));
        }
        node.appendChild(tags);

        // HP バー: 後ろの白いバー（trail）が少し遅れて減るので、どれだけ削れたかが見える
        const bar = document.createElement('div');
        bar.className = 'hp-bar';
        bar.innerHTML = '<i class="hp-trail"></i><span class="hp-fill"></span>';
        node.appendChild(bar);

        const hp = document.createElement('div');
        hp.className = 'hp-text';
        node.appendChild(hp);

        const status = document.createElement('div');
        status.className = 'unit-status';
        node.appendChild(status);

        return node;
    }

    function tag(className, text) {
        const s = document.createElement('span');
        s.className = className;
        s.textContent = text;
        return s;
    }

    function render(uid) {
        const u = units[uid];
        const ratio = Math.max(0, u.hp / u.data.max_hp);
        const fill = u.node.querySelector('.hp-fill');
        fill.style.width = `${ratio * 100}%`;
        fill.className = `hp-fill${ratio < 0.25 ? ' low' : ratio < 0.5 ? ' mid' : ''}`;
        u.node.querySelector('.hp-trail').style.width = `${ratio * 100}%`;
        u.node.querySelector('.hp-text').textContent = `${u.hp} / ${u.data.max_hp}`;
        u.node.classList.toggle('down', u.hp <= 0);
        u.node.classList.toggle('pinch', u.hp > 0 && ratio < 0.25);

        const st = u.node.querySelector('.unit-status');
        st.textContent = '';
        for (const [type, s] of Object.entries(u.status)) {
            st.appendChild(tag(`status status-${type}`, `${STATUS[type].short}${s.turns}`));
        }
    }

    function showWave(n) {
        el.enemies.textContent = '';
        for (const u of log.units.filter(u => u.side === 'enemy' && (u.wave ?? 1) === n)) {
            el.enemies.appendChild(units[u.uid].node);
            render(u.uid);
            if (!skipping && !reducedMotion) {
                replay(units[u.uid].node, 'enter');
            }
        }
        el.wave.textContent = waves > 1 ? `WAVE ${n} / ${waves}` : '';
    }

    // ---- ログ（テキスト） ----

    function addLog(text, className = '') {
        const li = document.createElement('li');
        li.textContent = text;
        if (className) {
            li.className = className;
        }
        el.log.appendChild(li);
        // ログの枠の中だけをスクロールする（ページ全体はスクロールさせず、バトル画面を見たままにする）
        el.log.scrollTop = el.log.scrollHeight;
    }

    const nameOf = uid => units[uid].data.name;

    function describeResult(actorUid, r) {
        const target = nameOf(r.target);
        switch (r.type) {
            case 'damage': {
                const eff = r.eff === 'weak' ? '（弱点！）' : r.eff === 'resist' ? '（いまひとつ）' : '';
                const ko = r.ko ? (units[r.target].data.side === 'ally' ? ` ${target} は倒れた…` : ` ${target} を倒した！`) : '';
                return `${target} に ${r.amount} ダメージ${eff}${ko}`;
            }
            case 'heal':
                return `${target} の HP が ${r.amount} 回復`;
            case 'status':
                if (r.status === 'taunt') {
                    return `${target} は敵の攻撃を引きつけている（受けるダメージ -${r.value}%・${r.turns}ターン）`;
                }
                return `${target} の${STATUS[r.status].name} ${r.value}%（${r.turns}ターン）`;
        }
        return '';
    }

    // ---- 演出 ----

    // ユニットの上に一時的な要素（数字・斬撃・きらめき）を出す
    function spawn(uid, className, text = '', life = 1100) {
        if (skipping) {
            return null;
        }
        const p = document.createElement('span');
        p.className = className;
        p.textContent = text;
        units[uid].node.appendChild(p);
        setTimeout(() => p.remove(), life / speed);
        return p;
    }

    async function showSplash(sub, main, className, hold = 900) {
        if (skipping || reducedMotion) {
            return;
        }
        el.splash.querySelector('.splash-sub').textContent = sub;
        el.splash.querySelector('.splash-main').textContent = main;
        el.splash.className = `battle-splash show ${className}`;
        await sleep(hold);
        el.splash.className = 'battle-splash';
    }

    async function showCutin(actor, skill) {
        const side = actor.data.side;
        el.cutin.querySelector('img').src = actor.data.cutin || actor.data.image;
        el.cutin.querySelector('.skill-cutin-name').textContent = actor.data.name;
        el.cutin.querySelector('.skill-cutin-skill').textContent = skill;
        el.cutin.className = `skill-cutin show side-${side}${actor.data.cutin ? ' has-stand' : ''}`;
        await sleep(820);
        el.cutin.className = 'skill-cutin';
    }

    async function playAction(ev) {
        const actor = units[ev.actor];
        const isSkill = ev.kind === 'skill';
        addLog(isSkill ? `${actor.data.name} の『${ev.skill}』！` : `${actor.data.name} の攻撃！`, isSkill ? 'log-skill' : '');

        if (!skipping) {
            if (isSkill) {
                el.banner.textContent = `${actor.data.name}『${ev.skill}』`;
                el.banner.className = `battle-banner show side-${actor.data.side}`;
                if (!reducedMotion) {
                    await showCutin(actor, ev.skill);
                } else {
                    await sleep(500);
                }
            }
            if (!reducedMotion) {
                actor.node.classList.add('acting');
            }
            await sleep(isSkill ? 220 : 260);
        }

        let quake = false;
        for (const r of ev.results) {
            const t = units[r.target];
            if (r.type === 'damage') {
                t.hp = r.hp;
                if (r.ko) {
                    t.status = {};
                }
                const eff = r.eff ?? 'none';
                const num = spawn(r.target, `popup damage eff-${eff}${isSkill ? ' skill' : ''}`, String(r.amount));
                if (num && eff !== 'none') {
                    num.dataset.tag = eff === 'weak' ? '弱点' : '耐性';
                }
                if (!skipping && !reducedMotion) {
                    spawn(r.target, `slash${isSkill ? ' big' : ''}`, '', 500)?.style.setProperty('--rot', `${Math.round(Math.random() * 60 - 30)}deg`);
                    replay(t.node, 'hit');
                    if (eff === 'weak' || (isSkill && r.ko)) {
                        quake = true;
                    }
                }
                if (r.ko) {
                    spawn(r.target, 'ko-stamp', t.data.side === 'ally' ? '戦闘不能' : '撃破', 1500);
                }
            } else if (r.type === 'heal') {
                t.hp = r.hp;
                spawn(r.target, 'popup heal', `+${r.amount}`);
                if (!skipping && !reducedMotion) {
                    replay(t.node, 'healed');
                    for (let i = 0; i < 6; i++) {
                        spawn(r.target, 'mote', '', 900)?.style.setProperty('--x', `${Math.round(Math.random() * 80 - 40)}px`);
                    }
                }
            } else if (r.type === 'status') {
                t.status[r.status] = { value: r.value, turns: r.turns };
                spawn(r.target, `popup buff buff-${r.status}`, STATUS[r.status].name);
                if (!skipping && !reducedMotion) {
                    replay(t.node, `aura-${r.status === 'def_down' ? 'down' : 'up'}`);
                }
            }
            render(r.target);
            addLog(`　${describeResult(ev.actor, r)}`, r.ko ? 'log-ko' : '');
        }
        if (quake) {
            replay(el.battle, 'quake');
        }

        await sleep(isSkill ? 620 : 480);
        actor.node.classList.remove('acting');
        el.banner.className = 'battle-banner';
    }

    function tickStatuses() {
        // サーバと同じく、ターンの終わりに残りターンを1つ減らす（表示用）
        for (const u of Object.values(units)) {
            for (const type of Object.keys(u.status)) {
                u.status[type].turns--;
            }
        }
    }

    async function play() {
        if (log.mode === 'pvp') {
            await showSplash(log.title, '対戦開始', 'start', 1200);
        } else {
            await showSplash(waves > 1 ? `全 ${waves} ウェーブ` : log.title, '作戦開始', 'start', 1200);
        }
        for (const ev of log.events) {
            switch (ev.t) {
                case 'wave':
                    if (ev.wave > 1) {
                        addLog(`— WAVE ${ev.wave} —`, 'log-wave');
                        await showSplash(ev.wave === waves ? '最終ウェーブ' : '次のウェーブ', `WAVE ${ev.wave}`, 'wave', 900);
                    }
                    showWave(ev.wave);
                    break;
                case 'turn':
                    if (ev.turn > 1) {
                        tickStatuses();
                        Object.keys(units).forEach(render);
                    }
                    el.turn.textContent = `ターン ${ev.turn}`;
                    if (!skipping && !reducedMotion) {
                        replay(el.turn, 'tick');
                    }
                    addLog(`ターン ${ev.turn}`, 'log-turn');
                    break;
                case 'action':
                    await playAction(ev);
                    break;
                case 'expire':
                    delete units[ev.target].status[ev.status];
                    render(ev.target);
                    addLog(`　${nameOf(ev.target)} の${STATUS[ev.status].name}が切れた`, 'log-muted');
                    break;
                case 'end':
                    await finish(ev.result);
                    break;
            }
        }
    }

    async function finish(result) {
        const label = RESULT_LABEL[result];
        addLog(`${label}！`, `log-end result-${result}`);
        el.banner.className = 'battle-banner';
        el.cutin.className = 'skill-cutin';
        el.skip.disabled = true;
        document.querySelectorAll('.battle-controls .speed').forEach(b => (b.disabled = true));
        el.battle.classList.add('ended', `ended-${result}`);

        // 決着の文字はスキップしたときも出す（何が起きたか分かるように）
        skipping = false;
        const stars = Number(el.battle.dataset.stars) || 0;
        const sub = log.mode === 'stage' && result === 'win' ? '★'.repeat(stars) + '☆'.repeat(3 - stars) : `${log.turns}ターン`;
        if (!reducedMotion) {
            el.splash.querySelector('.splash-sub').textContent = sub;
            el.splash.querySelector('.splash-main').textContent = label;
            el.splash.className = `battle-splash show end result-${result}`;
            await sleep(1300);
        }
        el.result.classList.add('show');
        // 結果パネルが画面の下にあるときは、見える位置までスクロール
        const rect = el.result.getBoundingClientRect();
        if (rect.top > window.innerHeight * 0.75) {
            el.result.scrollIntoView({ behavior: reducedMotion ? 'auto' : 'smooth', block: 'start' });
        }
    }

    // ---- 初期化 ----

    for (const u of log.units) {
        units[u.uid] = { data: u, hp: u.hp, node: createUnitNode(u), status: {} };
    }
    for (const u of log.units.filter(u => u.side === 'ally')) {
        el.allies.appendChild(units[u.uid].node);
        render(u.uid);
    }

    const speedButtons = document.querySelectorAll('.battle-controls .speed');
    function setSpeed(value) {
        speed = value;
        speedButtons.forEach(b => b.classList.toggle('active', Number(b.dataset.speed) === value));
        el.battle.style.setProperty('--speed', String(value));
    }
    if (![...speedButtons].some(b => Number(b.dataset.speed) === speed)) {
        speed = 1;
    }
    setSpeed(speed);
    speedButtons.forEach(btn => {
        btn.addEventListener('click', () => {
            setSpeed(Number(btn.dataset.speed));
            localStorage.setItem(SPEED_KEY, String(speed));
        });
    });
    el.skip.addEventListener('click', () => {
        skipping = true;
        el.cutin.className = 'skill-cutin';
        el.splash.className = 'battle-splash';
    });

    // 「視差効果を減らす」設定の人には演出をせず、すぐに結果を出す
    if (reducedMotion) {
        skipping = true;
    }
    play();
})();
