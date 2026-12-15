// ガチャ結果の演出
//   1. 「タップして開封」の信号の玉を表示
//   2. タップすると玉に力がたまり、今回の最高レアに合わせて色が上がっていく
//      （青 → A級以上なら紫 → S級なら金。S級は光の筋と画面の揺れつき）。最後に弾ける
//   3. 裏向きのカードが配られ、1枚ずつめくれる。A級以上はめくる前に光り、S級は光の柱と衝撃波
//   4. 特殊演出（カットイン）が設定されたカードの番が来たら、そのカードがめくれる直前に
//      「カードが震えて光る（ため）→ 足元 → フラッシュ → 顔 → フラッシュ → 立ち絵全体」を流す
//   5. 全部めくれたら、今回の結果のまとめ（レア度ごとの枚数・NEW・凸・メダル）を出す
// JavaScript が無い／動きを減らす設定のときは html に js クラスが付かないので、結果はそのまま表示される
(() => {
    const grid = document.querySelector('.card-grid');
    if (!grid || !document.documentElement.classList.contains('js')) return;

    const cards = [...grid.querySelectorAll('.card')];
    const summon = document.querySelector('.summon');
    const flash = document.querySelector('.flash');
    const cutin = document.querySelector('.cutin');
    const revealSkip = document.querySelector('.reveal-skip');
    const maxRarity = Number(grid.dataset.maxRarity || 1);
    const tierOf = (r) => (r >= 4 ? 2 : r >= 2 ? 1 : 0); // 0: B / 1: A / 2: S
    const maxTier = tierOf(maxRarity);

    // めくる前の「ため」と、めくった後に次のカードまであける時間（ミリ秒）。B / A / S の順
    const PRE_FLIP = [0, 280, 700];
    const AFTER_FLIP = [170, 340, 760];
    const DEAL_STEP = 45;      // カードを配る間隔
    const DEAL_TIME = 380;     // 1枚が配られるのにかかる時間
    const CHARGE_TIME = 900;   // カットイン前に、カードが震えて光る「ため」の時間
    // カットインの段階と、それぞれを見せる時間（ミリ秒）
    const CUTIN_STAGES = [
        ['feet', 1300], // 足元を大きく
        ['face', 1300], // 顔を大きく
        ['full', 2800], // 立ち絵全体と名前
    ];
    const CUTIN_LEAVE = 450;   // カットインが消えていく時間
    const AFTER_CUTIN = 700;   // カットインのカードがめくれた後、次のカードまで少し間をあける
    const cutinIndex = cutin ? Number(cutin.dataset.index) : -1;
    const timers = [];
    let finished = false;

    const later = (fn, ms) => timers.push(setTimeout(fn, ms));
    const overlayOpen = () => !summon.classList.contains('closed');

    // アニメーション用のクラスを付け直して、最初から再生する
    const replay = (el, cls) => {
        el.classList.remove(cls);
        void el.offsetWidth;
        el.classList.add(cls);
    };
    const doFlash = (kind = '') => {
        flash.className = 'flash';
        void flash.offsetWidth; // アニメーションを最初からやり直すため
        flash.className = `flash on ${kind}`.trim();
    };
    const quake = (strong = false) => replay(document.body, strong ? 'quake-strong' : 'quake');

    const sparkle = (card, count = 10, spread = 60) => {
        const box = card.querySelector('.card-flip');
        for (let i = 0; i < count; i++) {
            const s = document.createElement('span');
            s.className = 'sparkle';
            const angle = (Math.PI * 2 * i) / count + Math.random() * 0.3;
            const dist = spread + Math.random() * 40;
            s.style.setProperty('--dx', `${Math.cos(angle) * dist}px`);
            s.style.setProperty('--dy', `${Math.sin(angle) * dist}px`);
            box.appendChild(s);
            setTimeout(() => s.remove(), 900);
        }
    };
    // S級: カードのまわりに広がる光の輪
    const shockwave = (card) => {
        const ring = document.createElement('span');
        ring.className = 'shock-ring';
        card.querySelector('.card-flip').appendChild(ring);
        setTimeout(() => ring.remove(), 800);
    };

    const flipCard = (card, withEffects) => {
        card.classList.remove('glint');
        if (card.classList.contains('revealed')) return;
        card.classList.add('revealed');
        if (!withEffects) return;
        const rarity = Number(card.dataset.rarity);
        const tier = tierOf(rarity);
        if (tier >= 1) sparkle(card, tier === 2 ? 16 : 8, tier === 2 ? 70 : 50);
        if (tier === 2) {
            shockwave(card);
            doFlash(rarity >= 5 ? '' : 'gold');
            quake(rarity >= 5);
        }
    };

    const hideCutin = () => {
        if (!cutin) return;
        cutin.classList.remove('show', 'leave');
        CUTIN_STAGES.forEach(([n]) => cutin.classList.remove(`stage-${n}`));
    };

    // 特殊演出（カットイン）。終わったら next() を呼ぶ
    // 画像が読み込めない（ファイルが無い）ときは、カットインを飛ばしてすぐ next() へ
    const playCutin = (next) => {
        const img = cutin && cutin.querySelector('.cutin-img');
        if (!img) return next();

        let stage = -1;
        let stageTimer = null;
        let ended = false;

        const end = () => {
            if (ended) return;
            ended = true;
            clearTimeout(stageTimer);
            cutin.classList.add('leave');
            later(() => {
                hideCutin();
                next();
            }, CUTIN_LEAVE);
        };
        // 次の段階へ（段階が変わるたびにフラッシュ）
        const nextStage = () => {
            clearTimeout(stageTimer);
            stage++;
            if (stage >= CUTIN_STAGES.length) return end();
            const [name, time] = CUTIN_STAGES[stage];
            CUTIN_STAGES.forEach(([n]) => cutin.classList.remove(`stage-${n}`));
            cutin.classList.add(`stage-${name}`);
            doFlash();
            stageTimer = setTimeout(nextStage, time);
            timers.push(stageTimer);
        };
        const start = () => {
            cutin.classList.add('show');
            // タップすると次の段階へ進む
            cutin.addEventListener('click', () => { if (!ended) nextStage(); });
            nextStage();
        };

        if (img.complete) {
            return img.naturalWidth > 0 ? start() : next();
        }
        let waited = false;
        img.addEventListener('load', () => { if (!waited) { waited = true; start(); } }, { once: true });
        img.addEventListener('error', () => { if (!waited) { waited = true; next(); } }, { once: true });
        // 読み込みが遅すぎるときも待たずに進む
        later(() => { if (!waited) { waited = true; next(); } }, 1500);
    };

    // カードを前から1枚ずつめくる。A級以上はめくる前に光る。カットインのカードは、ため → カットイン → めくる
    const flipFrom = (i) => {
        if (finished) return;
        if (i >= cards.length) {
            later(finish, 500);
            return;
        }
        const card = cards[i];
        const tier = tierOf(Number(card.dataset.rarity));
        if (i === cutinIndex) {
            card.classList.add('charging');
            later(() => {
                playCutin(() => {
                    card.classList.remove('charging');
                    flipCard(card, true);
                    later(() => flipFrom(i + 1), AFTER_CUTIN);
                });
            }, CHARGE_TIME);
            return;
        }
        if (PRE_FLIP[tier] > 0) card.classList.add('glint');
        later(() => {
            flipCard(card, true);
            later(() => flipFrom(i + 1), AFTER_FLIP[tier]);
        }, PRE_FLIP[tier]);
    };

    // 演出を飛ばして全部表示する
    const finish = () => {
        if (finished) return;
        finished = true;
        timers.forEach(clearTimeout);
        summon.classList.add('closed');
        hideCutin();
        grid.classList.remove('dealing');
        cards.forEach((card) => {
            card.classList.remove('charging', 'glint');
            flipCard(card, false);
        });
        document.body.classList.add('reveal-done');
    };

    // 玉に集まってくる光の粒
    const spawnMotes = () => {
        const box = summon.querySelector('.summon-motes');
        for (let i = 0; i < 28; i++) {
            const m = document.createElement('i');
            const angle = Math.random() * Math.PI * 2;
            const dist = 180 + Math.random() * 220;
            m.style.setProperty('--x', `${Math.cos(angle) * dist}px`);
            m.style.setProperty('--y', `${Math.sin(angle) * dist}px`);
            m.style.animationDelay = `${Math.random() * 900}ms`;
            box.appendChild(m);
        }
    };

    const setText = (text) => {
        const el = summon.querySelector('.summon-text');
        el.textContent = text;
        replay(el, 'say');
    };

    const open = () => {
        if (summon.classList.contains('opening')) return;
        summon.classList.add('opening');
        setText('解析中……');
        spawnMotes();

        // 最高レアに合わせて、玉の色が段階的に上がっていく
        let t = 700;
        if (maxTier >= 1) {
            later(() => {
                summon.classList.add('lv-a');
                setText('反応あり……！');
                doFlash('soft');
            }, t);
            t += 650;
        }
        if (maxTier >= 2) {
            later(() => {
                summon.classList.add('lv-s');
                setText(maxRarity >= 5 ? '超高エネルギー反応！？' : '高エネルギー反応！');
                doFlash('gold');
                quake(maxRarity >= 5);
            }, t);
            t += 850;
        }
        // 弾けて、カードを配る
        later(() => {
            summon.classList.add('burst');
            doFlash(maxTier >= 2 ? '' : 'soft');
        }, t);
        later(() => {
            summon.classList.add('closed');
            grid.classList.add('dealing');
            later(() => {
                grid.classList.remove('dealing');
                flipFrom(0);
            }, DEAL_STEP * cards.length + DEAL_TIME);
        }, t + 380);
    };

    const stage = summon.querySelector('.summon-stage');
    stage.addEventListener('click', open);
    stage.setAttribute('aria-label', 'タップして開封');
    summon.querySelector('.summon-skip').addEventListener('click', (e) => {
        e.stopPropagation();
        finish();
    });
    if (revealSkip) revealSkip.addEventListener('click', finish);
    // めくっている途中でカードをクリックしたら、残りを一気にめくる
    grid.addEventListener('click', () => {
        if (!finished && !overlayOpen() && !(cutin && cutin.classList.contains('show'))) finish();
    });
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') finish();
        if ((e.key === 'Enter' || e.key === ' ') && overlayOpen()) {
            e.preventDefault();
            open();
        }
    });
    stage.focus({ preventScroll: true });
})();
