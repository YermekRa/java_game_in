// Браузер только рисует и анимирует. Правила HashMap и проверка ответов живут в PHP.
const $ = (id) => document.getElementById(id);
const calm = matchMedia('(prefers-reduced-motion: reduce)');

let mode = 'level';
let state = null;
let busy = false;
let ops = [];

function el(tag, props = {}, ...children) {
  const node = document.createElement(tag);
  for (const [name, value] of Object.entries(props)) {
    if (name === 'class') node.className = value;
    else if (name.startsWith('on')) node.addEventListener(name.slice(2), value);
    else if (name in node) node[name] = value;
    else node.setAttribute(name, value);
  }
  node.append(...children.filter((c) => c != null));
  return node;
}

// Разметка в текстах: `код` и **важное**.
function rich(text) {
  return text.split(/(`[^`]+`|\*\*[^*]+\*\*)/).filter(Boolean).map((part) => {
    if (part.length > 2 && part.startsWith('`')) return el('code', {}, part.slice(1, -1));
    if (part.startsWith('**')) return el('strong', {}, part.slice(2, -2));
    return part;
  });
}

const paragraphs = (text) => text.split('\n\n').map((p) => el('p', {}, ...rich(p)));

async function api(body) {
  const response = await fetch('api.php', body && {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(body),
  });
  const data = await response.json().catch(() => ({ error: 'Сервер ответил непонятно. Обновите страницу.' }));
  if (data.error) throw new Error(data.error);
  return data;
}

async function guarded(action) {
  if (busy) return;
  busy = true;
  try {
    await action();
  } catch (e) {
    const message = e instanceof TypeError ? 'Нет связи с сервером. Попробуйте ещё раз.' : e.message;
    $('task').querySelector('.feedback')?.remove();
    $('task').append(el('div', { class: 'feedback bad' }, message));
  } finally {
    busy = false;
  }
}

// ---------- Таблица ----------

function nodeCard({ key, value }, extra = '') {
  return el('span', { class: `node ${extra}`, 'data-key': key },
    el('b', {}, key),
    el('i', {}, value === null ? '?' : String(value)));
}

function drawBoard({ map, hand, waiting = [], mark = null, pick = null }) {
  const old = new Map([...document.querySelectorAll('.board .node')].map((n) => [n.dataset.key, {
    box: n.getBoundingClientRect(), text: n.textContent,
  }]));

  const full = map.size > map.threshold;
  $('stats').replaceChildren(
    el('span', {}, 'Бакетов ', el('b', {}, String(map.capacity))),
    el('span', { class: full ? 'over' : '' }, 'Пар ', el('b', {}, String(map.size))),
    el('span', {}, 'Порог ', el('b', {}, String(map.threshold))),
  );

  $('tray').replaceChildren(...[
    hand && el('span', { class: 'tray-label' }, hand.value === null ? 'Ищем' : 'В руках'),
    hand && nodeCard(hand, 'held'),
    waiting.length ? el('span', { class: 'tray-label' }, 'Ждут переезда') : null,
    ...waiting.map((key) => el('span', { class: 'node waiting', 'data-key': key }, el('b', {}, key))),
  ].filter(Boolean));

  $('buckets').replaceChildren(...map.table.map((chain, i) => {
    const row = el('button', {
      type: 'button',
      class: `bucket${i === mark ? ' marked' : ''}`,
      disabled: !pick,
      'aria-label': `Бакет ${i}: ${chain.map((n) => `${n.key} = ${n.value}`).join(', затем ') || 'пусто'}`,
      onclick: () => pick(i),
    }, el('span', { class: 'index' }, String(i)));
    const cells = el('span', { class: 'chain' });
    chain.forEach((n, j) => {
      if (j) cells.append(el('span', { class: 'next' }, 'next'));
      cells.append(nodeCard(n));
    });
    if (!chain.length) cells.append(el('span', { class: 'empty' }, 'null'));
    row.append(cells);
    return row;
  }));

  if (calm.matches) return;
  for (const n of document.querySelectorAll('.board .node')) {
    const was = old.get(n.dataset.key);
    if (!was) {
      n.animate([{ opacity: 0 }, { opacity: 1 }], 250);
      continue;
    }
    const now = n.getBoundingClientRect();
    const dx = was.box.left - now.left;
    const dy = was.box.top - now.top;
    if (dx || dy) {
      n.animate(
        [{ transform: `translate(${dx}px, ${dy}px)`, zIndex: 2 }, { transform: 'none', zIndex: 2 }],
        { duration: 550, easing: 'cubic-bezier(.2,.8,.2,1)' },
      );
    } else if (was.text !== n.textContent) {
      n.animate([{ transform: 'scale(1.15)' }, { transform: 'none' }], 400);
    }
  }
}

// ---------- Вычисление номера бакета ----------

function calcPanel(calc) {
  const cut = calc.bits.length - calc.used;
  return el('div', { class: 'calc' },
    el('div', { class: 'bits', 'aria-label': `Последние биты хеша: ${calc.bits.slice(cut)}` },
      el('span', { class: 'dim' }, '…'),
      ...[...calc.bits].map((bit, i) => el('span', { class: i < cut ? 'dim' : 'on' },
        bit, i < cut ? null : el('small', {}, String(2 ** (calc.bits.length - 1 - i)))))),
    el('details', {},
      el('summary', {}, `Откуда взялся хеш «${calc.key}»`),
      el('table', {},
        ...calc.rows.map((r) => el('tr', {},
          el('td', {}, `'${r.char}' = ${r.code}`),
          el('td', {}, `31 · ${r.prev} + ${r.code} = ${r.h}`)))),
      el('p', {}, ...rich(`Это \`hashCode()\`: ${calc.hashCode}. Дальше HashMap подмешивает старшие биты к младшим, \`h ^ (h >>> 16)\`, и получает ${calc.hash}. Последние биты этого числа показаны выше.`))));
}

// ---------- Код ----------

function listing(title, { lines, active }) {
  return el('figure', {},
    el('figcaption', {}, title),
    el('pre', {}, ...lines.map((line, i) => el('span', { class: active.includes(i) ? 'line active' : 'line' }, line))));
}

function drawCode(program, inner) {
  $('code').replaceChildren(
    listing('Ваша программа', program),
    listing(`Внутри HashMap: ${inner.method} (упрощённо)`, inner),
  );
}

// ---------- Уровень ----------

function drawProgress() {
  $('progress').hidden = mode !== 'level' || !state;
  if (!state) return;
  $('progress').replaceChildren(
    el('progress', { max: state.total, value: state.step, 'aria-label': 'Пройдено шагов' }),
    el('span', {}, `${state.step} из ${state.total}`),
  );
}

function drawLevel() {
  drawProgress();
  const { view, step } = state;
  if (!view) return drawFinish();

  drawBoard({ ...view, pick: view.kind === 'bucket' ? answer : null });
  drawCode(view.program, view.inner);
  $('task').replaceChildren(
    el('p', { class: 'step' }, `Шаг ${step + 1}`),
    el('h2', {}, view.title),
    ...paragraphs(view.text),
    ...(view.calc ? [calcPanel(view.calc)] : []),
    ...(view.kind === 'choice' ? [el('div', { class: 'options' },
      ...view.options.map((text, i) => el('button', { type: 'button', onclick: () => answer(i) }, text)))] : []),
  );
}

function answer(value) {
  guarded(async () => {
    const { view } = state;
    const result = await api({ action: 'answer', step: state.step, value });
    if (result.stale) {
      state = result.state;
      return drawLevel();
    }

    const task = $('task');
    task.querySelector('.feedback')?.remove();
    const buttons = view.kind === 'choice' ? task.querySelectorAll('.options button') : null;

    if (!result.correct) {
      state.mistakes = result.state.mistakes;
      const target = buttons ? buttons[value] : $('buckets').children[value];
      target.classList.add('wrong');
      if (buttons) target.disabled = true;
      else setTimeout(() => target.classList.remove('wrong'), 900);
      task.append(el('div', { class: 'feedback bad' }, ...rich(result.feedback)));
      return;
    }

    const { after } = result;
    state = result.state;
    buttons?.forEach((b, i) => {
      b.disabled = true;
      if (i === value) b.classList.add('right');
    });
    drawBoard({
      map: after.map,
      hand: after.keepHand ? view.hand : null,
      waiting: after.waiting,
      mark: view.kind === 'bucket' ? value : view.mark,
    });
    drawCode(view.program, after.inner ?? { ...view.inner, active: after.active });
    drawProgress();
    const next = el('button', { type: 'button', class: 'primary', onclick: drawLevel },
      state.view ? 'Дальше' : 'Итог');
    task.append(el('div', { class: 'feedback good' }, el('p', {}, ...rich(result.feedback)), next));
    next.focus({ preventScroll: true });
    next.scrollIntoView({ block: 'nearest', behavior: calm.matches ? 'auto' : 'smooth' });
  });
}

const mistakesText = (n) => {
  const form = { one: 'ошибка', few: 'ошибки', many: 'ошибок' }[new Intl.PluralRules('ru').select(n)];
  return `${n} ${form}`;
};

function drawFinish() {
  const { mistakes, best } = state;
  $('task').replaceChildren(
    el('h2', {}, 'Уровень пройден'),
    el('p', {}, mistakes ? `В этот раз: ${mistakesText(mistakes)}. Лучший результат: ${mistakesText(best)}.` : 'Без единой ошибки.'),
    el('p', {}, 'Что теперь можно объяснить другому:'),
    el('ul', {},
      el('li', {}, 'Номер бакета вычисляется из хеша ключа, поэтому поиск быстрый.'),
      el('li', {}, 'При коллизии пары живут в одном бакете цепочкой.'),
      el('li', {}, 'Повторный ключ заменяет значение.'),
      el('li', {}, 'Когда пар больше порога, таблица удваивается.'),
      el('li', {}, ...rich('Нужный узел в бакете находят `hashCode` и `equals` вместе.'))),
    el('p', {}, ...rich('В обычном `new HashMap<>()` сразу 16 бакетов и порог 12. Мы взяли 4, чтобы расширение случилось быстрее.')),
    el('div', { class: 'row' },
      el('button', { type: 'button', class: 'primary', onclick: () => setMode('sandbox') }, 'Открыть песочницу'),
      el('button', { type: 'button', onclick: restart }, 'Пройти ещё раз')),
  );
}

function restart() {
  guarded(async () => {
    state = await api({ action: 'restart' });
    drawLevel();
  });
}

async function openLevel() {
  state = await api();
  if (!state.view) {
    // После перезагрузки на финише показываем последнюю таблицу через песочницу.
    const final = [['ant', 150], ['cat', 4], ['cow', 2], ['fox', 5]].map(([key, value]) => ({ op: 'put', key, value }));
    drawBoard({ map: (await api({ action: 'sandbox', ops: final })).map });
    $('code').replaceChildren();
  }
  drawLevel();
}

// ---------- Песочница ----------

function sandboxForm() {
  const key = el('input', { id: 'key', maxLength: 20, required: true, autocomplete: 'off', placeholder: 'например, Aa' });
  const value = el('input', { id: 'value', type: 'number', step: 1, value: '1' });
  const run = (op) => {
    if (!key.reportValidity() || (op === 'put' && !value.reportValidity())) return;
    guarded(async () => {
      const entry = { op, key: key.value };
      if (op === 'put') entry.value = Number(value.value);
      await playSandbox([...ops, entry]);
      key.select();
    });
  };
  return el('form', { onsubmit: (e) => { e.preventDefault(); run('put'); } },
    el('div', { class: 'fields' },
      el('label', {}, 'Ключ', key),
      el('label', {}, 'Значение', value)),
    el('div', { class: 'row' },
      el('button', { type: 'submit', class: 'primary' }, 'put'),
      el('button', { type: 'button', onclick: () => run('get') }, 'get'),
      el('button', { type: 'button', onclick: () => run('remove') }, 'remove'),
      el('button', { type: 'button', class: 'quiet', onclick: () => guarded(() => playSandbox([])) }, 'Очистить')));
}

async function playSandbox(nextOps) {
  const result = await api({ action: 'sandbox', ops: nextOps });
  ops = nextOps;
  drawBoard({ map: result.map, mark: result.mark });
  $('task').querySelector('.feedback')?.remove();
  $('result').replaceChildren(
    el('p', {}, ...rich(result.message)),
    ...(result.calc ? [calcPanel(result.calc)] : []));
  const program = ['Map<String, Integer> map = new HashMap<>(4);',
    ...ops.map((o) => `map.${o.op}(${JSON.stringify(o.key)}${o.op === 'put' ? `, ${o.value}` : ''});`)];
  $('code').replaceChildren(listing('Ваша программа', { lines: program, active: [program.length - 1] }));
}

async function openSandbox() {
  $('task').replaceChildren(
    el('h2', {}, 'Песочница'),
    el('p', {}, ...rich('Кладите любые ключи и смотрите, куда они попадут. Попробуйте `Aa` и `BB`: у них одинаковый `hashCode`, и расширение их не разделит.')),
    sandboxForm(),
    el('div', { id: 'result' }));
  await playSandbox(ops);
}

// ---------- Запуск ----------

function setMode(next) {
  guarded(async () => {
    mode = next;
    document.querySelectorAll('[data-mode]').forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.mode === mode)));
    drawProgress();
    await (mode === 'level' ? openLevel() : openSandbox());
  });
}

document.querySelectorAll('[data-mode]').forEach((b) => b.addEventListener('click', () => setMode(b.dataset.mode)));
setMode('level');
