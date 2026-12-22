(() => {
  const art = document.querySelector('.qc-art');
  if (!art || !window.IntersectionObserver || !window.matchMedia) return;
  const button = art.querySelector('.qc-orbit-replay');
  const still = art.querySelector('.qc-walking-cat');
  if (!button || !still || !still.decode) return;
  const preference = window.matchMedia('(prefers-reduced-motion: reduce)');
  let visible = false;
  let ready = false;
  let seen = false;
  let playing = false;
  try { seen = sessionStorage.getItem('qcat-orbit-seen') === '1'; } catch {}

  function stop() {
    playing = false;
    art.classList.remove('is-revealing', 'is-paused');
    button.removeAttribute('aria-disabled');
  }
  function play() {
    if (playing || !ready || !visible || preference.matches || document.hidden) return;
    seen = true;
    playing = true;
    button.setAttribute('aria-disabled', 'true');
    art.classList.add('is-revealing');
    try { sessionStorage.setItem('qcat-orbit-seen', '1'); } catch {}
  }
  function update() {
    button.hidden = !ready || preference.matches;
    if (preference.matches) return stop();
    if (playing) art.classList.toggle('is-paused', !visible || document.hidden);
    else if (!seen) play();
  }
  function onAnimationEnd(event) {
    if (event.animationName === 'qc-draw-orbit') stop();
  }
  function dispose(event) {
    if (event.persisted) return;
    observer.disconnect();
    document.removeEventListener('visibilitychange', update);
    preference.removeEventListener('change', update);
    button.removeEventListener('click', play);
    art.removeEventListener('animationend', onAnimationEnd);
    window.removeEventListener('pagehide', dispose);
  }
  const observer = new IntersectionObserver(entries => {
    visible = entries[0].isIntersecting;
    update();
  });
  preference.addEventListener('change', update);
  document.addEventListener('visibilitychange', update);
  art.addEventListener('animationend', onAnimationEnd);
  button.addEventListener('click', play);
  window.addEventListener('pagehide', dispose);
  observer.observe(art);
  still.decode().then(() => { ready = true; update(); }, () => dispose({persisted: false}));
})();
