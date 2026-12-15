// チーム編成: 枠を選んで、下の所持キャラを押すと入る
// 保存するのは各枠の <select name="slots[n]">（JavaScript が無くても select で編成できる）
(function () {
    'use strict';

    const dataEl = document.getElementById('team-cards');
    if (!dataEl) {
        return;
    }
    const cards = JSON.parse(dataEl.textContent);
    const ATTR_LABEL = { ether: 'エーテル', fire: '炎', ice: '氷', physical: '物理', electric: '電気' };

    const slots = [...document.querySelectorAll('.slot')];
    const selectOf = slot => slot.querySelector('select');
    const roster = document.getElementById('roster');
    let active = slots.find(s => s.classList.contains('is-active')) || slots[0];

    function el(tag, className, text) {
        const e = document.createElement(tag);
        if (className) {
            e.className = className;
        }
        if (text !== undefined) {
            e.textContent = text;
        }
        return e;
    }

    // 枠の見た目を select の値から作り直す
    function renderSlot(slot, animate) {
        const c = cards[selectOf(slot).value] || null;
        slot.classList.toggle('is-empty', !c);
        const art = slot.querySelector('.slot-art');
        const info = slot.querySelector('.slot-info');
        art.querySelector('img')?.remove();
        info.textContent = '';
        if (c) {
            const img = el('img', c.stand ? 'stand-cutout' : 'is-icon');
            if (c.stand) {
                img.dataset.cutoutSize = '600';
                if (c.frame) {
                    img.dataset.frame = c.frame;
                }
            }
            img.src = c.stand || c.icon;
            img.alt = '';
            art.prepend(img);
            if (c.stand && window.standCutout) {
                window.standCutout(img); // 背景を切り抜き、表示範囲をそろえる（js/stand_cutout.js）
            }

            const badges = el('span', 'slot-badges');
            badges.append(el('span', `rank-chip rarity-${c.rarity}`, c.rank));
            badges.append(el('span', `attr-badge attr-${c.attr}`, c.attrLabel));
            badges.append(el('span', 'role-badge', c.roleLabel));
            info.append(badges, el('strong', 'slot-name', c.name), el('span', 'slot-sub', `Lv${c.level}・戦力 ${c.power.toLocaleString()}`));
            if (animate && !matchMedia('(prefers-reduced-motion: reduce)').matches) {
                slot.classList.remove('just-set');
                void slot.offsetWidth;
                slot.classList.add('just-set');
            }
        }
    }

    function renderSummary() {
        const chosen = slots.map(s => cards[selectOf(s).value]).filter(Boolean);
        document.getElementById('squad-power').textContent = chosen.reduce((sum, c) => sum + c.power, 0).toLocaleString();
        for (const li of document.querySelectorAll('#squad-roles li')) {
            li.classList.toggle('is-on', chosen.some(c => c.role === li.dataset.role));
        }
        const attrs = document.getElementById('squad-attrs');
        attrs.textContent = '';
        for (const a of [...new Set(chosen.map(c => c.attr))]) {
            attrs.append(el('span', `attr-badge attr-${a}`, ATTR_LABEL[a]));
        }

        // 所持キャラに「どの枠にいるか」を表示
        const placed = {};
        slots.forEach(s => {
            if (selectOf(s).value) {
                placed[selectOf(s).value] = s.dataset.pos;
            }
        });
        for (const btn of roster.querySelectorAll('.roster-card')) {
            const pos = placed[btn.dataset.id];
            btn.classList.toggle('is-placed', Boolean(pos));
            btn.querySelector('.roster-slot').textContent = pos ? `枠${pos}` : '';
            btn.setAttribute('aria-pressed', pos ? 'true' : 'false');
        }
    }

    function setActive(slot) {
        active = slot;
        slots.forEach(s => s.classList.toggle('is-active', s === slot));
    }

    function nextEmpty(from) {
        const start = slots.indexOf(from);
        for (let i = 1; i <= slots.length; i++) {
            const s = slots[(start + i) % slots.length];
            if (!selectOf(s).value) {
                return s;
            }
        }
        return null;
    }

    // キャラを今の枠に入れる。ほかの枠にいたら、今の枠のキャラと入れ替える
    function assign(id) {
        const target = selectOf(active);
        if (target.value === id) {
            return;
        }
        const other = slots.find(s => s !== active && selectOf(s).value === id);
        if (other) {
            selectOf(other).value = target.value;
            renderSlot(other, true);
        }
        target.value = id;
        renderSlot(active, true);
        renderSummary();
        // 空いている枠があれば次へ進む（続けて選べるように）
        const next = nextEmpty(active);
        if (next) {
            setActive(next);
        }
    }

    for (const slot of slots) {
        slot.querySelector('.slot-pick').addEventListener('click', () => {
            setActive(slot);
            if (window.matchMedia('(max-width: 720px)').matches) {
                roster.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
        });
        slot.querySelector('.slot-clear').addEventListener('click', () => {
            selectOf(slot).value = '';
            renderSlot(slot, false);
            renderSummary();
            setActive(slot);
        });
        selectOf(slot).addEventListener('change', () => {
            // select で選んだときも、同じキャラが2つの枠に入らないようにする
            const id = selectOf(slot).value;
            const other = id && slots.find(s => s !== slot && selectOf(s).value === id);
            if (other) {
                selectOf(other).value = '';
                renderSlot(other, false);
            }
            renderSlot(slot, true);
            renderSummary();
        });
    }

    roster.addEventListener('click', e => {
        const btn = e.target.closest('.roster-card');
        if (btn) {
            assign(btn.dataset.id);
        }
    });

    for (const chip of document.querySelectorAll('.roster-filter .chip')) {
        chip.addEventListener('click', () => {
            document.querySelectorAll('.roster-filter .chip').forEach(c => c.classList.toggle('is-on', c === chip));
            for (const btn of roster.querySelectorAll('.roster-card')) {
                btn.parentElement.hidden = Boolean(chip.dataset.filter) && btn.dataset.role !== chip.dataset.filter;
            }
        });
    }

    renderSummary();
})();
