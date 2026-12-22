/**
 * QUANTUM CUT — Duolingo-style lesson player.
 * Data comes from the server-rendered #dlx-data JSON block (CSP-safe), all
 * DOM is built with classes only (no inline handlers, no inline styles).
 */
(() => {
  'use strict';

  const dataEl = document.getElementById('dlx-data');
  const root = document.getElementById('dlx');
  if (!dataEl || !root || !window.JSON) return;
  let data;
  try { data = JSON.parse(dataEl.textContent || '{}'); } catch { return; }
  if (!data || !Array.isArray(data.sections)) return;

  const stage = root.querySelector('#dlx-stage');
  const foot = root.querySelector('#dlx-foot');
  const bar = root.querySelector('.dlx-progress i');
  const barWrap = root.querySelector('.dlx-progress');
  const heartsEl = root.querySelector('.dlx-hearts');

  // Build the step list: concept cards first, then graded exercises.
  const steps = [];
  for (const section of data.sections) steps.push({ type: 'card', section });
  for (const exercise of data.exercises || []) {
    if (exercise.kind === 'choice' && Array.isArray(exercise.options)) steps.push({ type: 'quiz', exercise });
    else if (exercise.kind === 'text' && exercise.answer != null) steps.push({ type: 'quiz', exercise });
  }

  let stepIndex = 0;
  let hearts = 5;
  let correct = 0;
  let graded = 0;
  let selected = null;   // chosen choice index or text answer
  let checked = false;    // whether the current quiz step was checked
  let finished = false;

  const el = (tag, className, text) => {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (text != null) node.textContent = text;
    return node;
  };

  /** KaTeX rendering for $...$ inside dynamically built cards (same rule as math.js). */
  const renderMath = (container) => {
    if (!window.katex) return;
    const walker = document.createTreeWalker(container, NodeFilter.SHOW_TEXT);
    const nodes = [];
    while (walker.nextNode()) if (walker.currentNode.data.includes('$')) nodes.push(walker.currentNode);
    for (const node of nodes) {
      const fragment = new DocumentFragment();
      const pattern = /(\$\$|\$)([\s\S]+?)\1/g;
      let cursor = 0;
      for (const match of node.data.matchAll(pattern)) {
        fragment.append(node.data.slice(cursor, match.index));
        const box = document.createElement('bdi');
        box.dir = 'ltr';
        try {
          window.katex.render(match[2], box, { output: 'mathml', displayMode: match[1] === '$$', trust: false, strict: false });
        } catch {
          box.textContent = match[2];
        }
        fragment.append(box);
        cursor = match.index + match[0].length;
      }
      fragment.append(node.data.slice(cursor));
      node.replaceWith(fragment);
    }
  };

  const paintHearts = () => {
    heartsEl.textContent = '';
    for (let i = 0; i < 5; i++) heartsEl.append(el('span', i < hearts ? 'dlx-heart' : 'dlx-heart is-lost', '♥'));
    heartsEl.setAttribute('aria-label', hearts + ' قلب باقی‌مانده');
  };

  const paintProgress = () => {
    const pct = steps.length ? Math.round((stepIndex / steps.length) * 100) : 100;
    bar.setAttribute('class', 'w' + pct);
    barWrap.setAttribute('aria-valuenow', String(pct));
  };

  const clearStage = () => { stage.textContent = ''; foot.textContent = ''; };

  /** A concept card with an eyebrow label and body text. */
  const playCard = () => {
    const { section } = steps[stepIndex];
    const card = el('section', 'dlx-card');
    card.append(el('p', 'dlx-eyebrow', section.label));
    if (stepIndex === 0) card.append(el('h2', 'dlx-card-title', data.title));
    const body = el('div', 'dlx-card-body');
    body.innerHTML = section.html;
    card.append(body);
    stage.append(card);
    renderMath(card);
    const row = el('div', 'dlx-actions');
    const next = el('button', 'dlx-primary', stepIndex === steps.length - 1 ? 'شروع تمرین' : 'ادامه');
    next.type = 'button';
    next.addEventListener('click', () => { stepIndex += 1; render(); });
    row.append(next);
    foot.append(row);
  };

  /** Answer comparison that forgives digit script and spacing differences. */
  const normalize = (value) => {
    const fa = '۰۱۲۳۴۵۶۷۸۹', ar = '٠١٢٣٤٥٦٧٨٩';
    let text = String(value == null ? '' : value).trim().toLowerCase();
    text = text.replace(/[۰-۹]/g, (d) => String(fa.indexOf(d)))
               .replace(/[٠-٩]/g, (d) => String(ar.indexOf(d)))
               .replace(/[\u200c\u200f\u200e\s]+/g, ' ');
    return text;
  };

  const textAnswerOk = (given, expected) => {
    const a = normalize(given), b = normalize(expected);
    if (a === b) return true;
    const na = parseFloat(a.replace(/[^0-9.\-]/g, '')), nb = parseFloat(b.replace(/[^0-9.\-]/g, ''));
    if (!Number.isNaN(na) && !Number.isNaN(nb) && Math.abs(na - nb) <= Math.max(1e-9, Math.abs(nb) * 0.01)) return true;
    return false;
  };

  /** A graded exercise: pick an answer, check it, see feedback. */
  const playQuiz = () => {
    const exercise = steps[stepIndex].exercise;
    checked = false;
    selected = null;
    const card = el('section', 'dlx-card dlx-card-quiz');
    card.append(el('p', 'dlx-eyebrow', gradedLabel()));
    const prompt = el('p', 'dlx-prompt', exercise.prompt);
    card.append(prompt);

    let checkBtn = null;
    const enableCheck = () => { if (checkBtn) checkBtn.disabled = selected === null; };

    if (exercise.kind === 'choice') {
      const list = el('div', 'dlx-options');
      exercise.options.forEach((option, index) => {
        const optionBtn = el('button', 'dlx-option', option);
        optionBtn.type = 'button';
        optionBtn.addEventListener('click', () => {
          if (checked) return;
          selected = index;
          for (const sibling of list.children) sibling.classList.remove('is-selected');
          optionBtn.classList.add('is-selected');
          enableCheck();
        });
        list.append(optionBtn);
      });
      card.append(list);
    } else {
      const input = el('input', 'dlx-input');
      input.type = 'text';
      input.autocomplete = 'off';
      input.setAttribute('dir', 'auto');
      input.setAttribute('placeholder', 'پاسخ خود را بنویسید…');
      input.addEventListener('input', () => { selected = input.value; enableCheck(); });
      input.addEventListener('keydown', (event) => {
        if (event.key === 'Enter' && input.value.trim() !== '') check(exercise, card);
      });
      card.append(input);
      card.append(el('p', 'dlx-hint', 'برای پاسخ‌های عددی، یکا را لازم نیست بنویسید.'));
      // Focus once the card is on the page.
      setTimeout(() => input.focus(), 50);
    }

    stage.append(card);

    const row = el('div', 'dlx-actions');
    checkBtn = el('button', 'dlx-primary', 'بررسی');
    checkBtn.type = 'button';
    checkBtn.disabled = true;
    checkBtn.addEventListener('click', () => check(exercise, card));
    row.append(checkBtn);
    foot.append(row);
  };

  const gradedLabel = () => (graded === 0 ? 'تمرین ۱' : 'تمرین ' + toFa(graded + 1));
  const toFa = (n) => String(n).replace(/[0-9]/g, (d) => '۰۱۲۳۴۵۶۷۸۹'[d]);

  const check = (exercise, card) => {
    if (checked) return;
    checked = true;
    graded += 1;
    const isChoice = exercise.kind === 'choice';
    const isCorrect = isChoice
      ? selected === exercise.answerIndex
      : textAnswerOk(selected == null ? '' : String(selected), String(exercise.answer));
    const solutionText = isChoice ? String(exercise.options[exercise.answerIndex]) : String(exercise.answer);

    const feedback = el('div', 'dlx-feedback ' + (isCorrect ? 'is-correct' : 'is-wrong'));
    feedback.append(el('p', 'dlx-feedback-title', isCorrect ? 'درست بود!' : 'پاسخ درست: ' + solutionText));
    if (exercise.explanation) feedback.append(el('p', 'dlx-feedback-note', exercise.explanation));
    if (isChoice) {
      const buttons = card.querySelectorAll('.dlx-option');
      buttons.forEach((button, index) => {
        button.disabled = true;
        if (index === exercise.answerIndex) button.classList.add('is-right');
        else if (index === selected) button.classList.add('is-wrong');
      });
    } else {
      const input = card.querySelector('.dlx-input');
      if (input) { input.disabled = true; input.classList.add(isCorrect ? 'is-right' : 'is-wrong'); }
    }

    if (isCorrect) correct += 1;
    else {
      hearts = Math.max(0, hearts - 1);
      paintHearts();
    }

    foot.textContent = '';
    const row = el('div', 'dlx-actions');

    if (hearts === 0) {
      // Never block learning: offer to keep going or restart the practice set.
      const panel = el('div', 'dlx-zero');
      panel.append(el('p', 'dlx-feedback-title', 'قلب‌ها تمام شد!'));
      panel.append(el('p', 'dlx-feedback-note', 'می‌توانید همین‌طور ادامه دهید یا تمرین‌ها را از اول شروع کنید.'));
      const keep = el('button', 'dlx-primary', 'ادامهٔ تمرین');
      keep.type = 'button';
      keep.addEventListener('click', () => { panel.remove(); advance(); });
      const retry = el('button', 'dlx-ghost', 'تمرین از اول');
      retry.type = 'button';
      retry.addEventListener('click', () => restartExercises());
      panel.append(keep, retry);
      foot.append(panel);
      stage.append(feedback);
      return;
    }

    row.append(advanceButton());
    foot.append(row);
    stage.append(feedback);
  };

  const advanceButton = () => {
    const next = el('button', 'dlx-primary', stepIndex === steps.length - 1 ? 'پایان و ثبت نتیجه' : 'ادامه');
    next.type = 'button';
    next.addEventListener('click', advance);
    return next;
  };

  const advance = () => { stepIndex += 1; render(); };

  /** Restart only the graded part (Duolingo "practice again" after losing hearts). */
  const restartExercises = () => {
    stepIndex = steps.findIndex((step) => step.type === 'quiz');
    hearts = 5;
    graded = 0;
    correct = 0;
    paintHearts();
    render();
  };

  /** Final screen: score, XP and the saved result from the server. */
  const playEnd = async () => {
    clearStage();
    paintProgress();
    const card = el('section', 'dlx-card dlx-card-end');
    card.append(el('p', 'dlx-eyebrow', 'به پایان درس رسیدید'));
    const score = graded ? Math.round((correct / graded) * 100) : 100;
    card.append(el('h2', 'dlx-end-title', score === 100 ? 'بی‌نقص!' : score >= 70 ? 'آفرین!' : 'تمرین بیشتر!'));
    const facts = el('div', 'dlx-end-facts');
    facts.append(el('p', 'dlx-fact', 'دقت: ' + toFa(score) + '٪ (' + toFa(correct) + ' از ' + toFa(graded) + ')'));
    card.append(facts);
    stage.append(card); // visible while the save request is in flight

    let saveNote = null;
    if (data.finish && data.csrf) {
      const body = new URLSearchParams();
      body.set('action', data.finish.action);
      body.set('csrf', data.csrf);
      for (const [key, value] of Object.entries(data.finish)) if (key !== 'action') body.set(key, String(value));
      body.set('correct', String(graded ? correct : 1));
      body.set('total', String(Math.max(1, graded)));
      try {
        const response = await fetch('/education', {
          method: 'POST',
          headers: { 'Accept': 'application/json', 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
          body: body.toString(),
          credentials: 'same-origin',
        });
        const result = await response.json().catch(() => null);
        if (response.ok && result && result.ok) {
          if (result.xp > 0) facts.append(el('p', 'dlx-fact dlx-fact-xp', 'امتیاز: +' + toFa(result.xp)));
          else facts.append(el('p', 'dlx-fact dlx-fact-xp', 'امتیاز این فعالیت برای امروز قبلاً ثبت شده است.'));
          facts.append(el('p', 'dlx-fact', 'روز پیوستهٔ تمرین: ' + toFa(result.streak)));
          if (result.level && result.level.title_fa) facts.append(el('p', 'dlx-fact', 'سطح: ' + result.level.title_fa));
        } else {
          saveNote = el('p', 'dlx-fact dlx-fact-warn', (result && result.detail) || 'نتیجهٔ شما ثبت نشد.');
          const login = el('a', 'dlx-ghost', 'ورود به حساب انجمن');
          login.href = '/account';
          facts.append(login);
        }
      } catch {
        saveNote = el('p', 'dlx-fact dlx-fact-warn', 'ثبت نتیجه در دسترس نیست؛ اتصال خود را بررسی کنید.');
      }
    }
    if (saveNote) card.append(saveNote);

    const row = el('div', 'dlx-actions');
    const back = el('a', 'dlx-primary', 'بازگشت به مسیر یادگیری');
    back.href = data.backHref || '/education';
    row.append(back);
    if (graded > 0) {
      const again = el('button', 'dlx-ghost', 'تمرین دوباره');
      again.type = 'button';
      again.addEventListener('click', () => restartExercises());
      row.append(again);
    }
    foot.append(row);
  };

  const render = () => {
    clearStage();
    paintProgress();
    if (stepIndex >= steps.length) { playEnd(); return; }
    const step = steps[stepIndex];
    if (step.type === 'card') playCard();
    else playQuiz();
  };

  /** Intro screen for a lesson the student already completed. */
  const playIntro = () => {
    clearStage();
    const card = el('section', 'dlx-card dlx-card-end');
    card.append(el('p', 'dlx-eyebrow', data.chapterTitle || 'درس'));
    card.append(el('h2', 'dlx-card-title', data.title));
    card.append(el('p', 'dlx-card-body', 'شما این درس را قبلاً کامل کرده‌اید. می‌توانید برای مرور دوباره تمرین‌ها را از نو حل کنید.'));
    stage.append(card);
    const row = el('div', 'dlx-actions');
    const start = el('button', 'dlx-primary', 'مرور درس');
    start.type = 'button';
    start.addEventListener('click', () => { stepIndex = 0; render(); });
    const back = el('a', 'dlx-ghost', 'بازگشت به مسیر');
    back.href = data.backHref || '/education';
    row.append(start, back);
    foot.append(row);
  };

  // Progressive enhancement: replace the classic reader with the player.
  const reader = document.querySelector('.learn-reader');
  if (reader) reader.hidden = true;
  root.hidden = false;
  paintHearts();
  if (data.completed && data.kind === 'lesson') playIntro();
  else if (steps.length === 0) { stepIndex = 0; playEnd(); }
  else render();
})();
