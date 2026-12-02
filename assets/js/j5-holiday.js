/* J5-HOLIDAY (2026-12): garland lights, falling snow and the holiday bar
   controls on the home page hero. Loaded only while the overlay is on
   (inc/j5-holiday.php). Decorative layers never take clicks. */
(() => {
  'use strict';
  const hero = document.querySelector('body.j5-holiday-home .j5-hero');
  if (!hero || hero.querySelector('.j5-xmas-garland')) return;

  function decorative(tag, className) {
    const node = document.createElement(tag);
    node.className = className;
    node.setAttribute('aria-hidden', 'true');
    return node;
  }
  const canvas = decorative('canvas', 'j5-xmas-snow');
  const garland = decorative('div', 'j5-xmas-garland');
  hero.prepend(canvas, garland);

  // Glow positions sit over the individual glass bulbs in garland.webp (percent of one swag).
  const filaments = [[4.3,35],[12.1,48],[20,60],[29.2,67],[37.4,75],
    [44.4,76],[50,83],[59.5,71],[68.5,68],[77.6,62],[87.7,49],[95.7,36]];
  function sizeGarland() {
    const width = innerWidth <= 760 ? 290 : Math.max(320, Math.min(innerWidth * .34, 560));
    const count = Math.ceil(hero.clientWidth / (width - 4)) + 1;
    if (count === garland.childElementCount) return;
    const branches = document.createDocumentFragment();
    for (let j = 0; j < count; j++) {
      const swag = decorative('span', 'j5-xmas-swag');
      filaments.forEach(([x, y], index) => {
        const glow = document.createElement('i');
        glow.style.setProperty('--x', x + '%');
        glow.style.setProperty('--y', y + '%');
        glow.style.setProperty('--period', (2.8 + (j + index) % 4 * .61) + 's');
        glow.style.setProperty('--offset', -(j * 2.8 + index * .83) + 's');
        glow.style.setProperty('--glow', [2, 6, 9].includes(index) ? '#f13a3175' : '#ffbd5b85');
        swag.append(glow);
      });
      branches.append(swag);
    }
    garland.replaceChildren(branches);
  }

  const ctx = canvas.getContext('2d');
  const reduced = matchMedia('(prefers-reduced-motion: reduce)');
  const snowKey = 'j5-holiday-snow';
  const barKey = 'j5-holiday-bar';
  let choice;
  try { choice = localStorage.getItem(snowKey); } catch (e) { /* Storage is optional. */ }
  let snowOn = !reduced.matches && choice !== 'off';
  let inView = true;
  let frame = 0;
  let lastTime = 0;
  let width = 0;
  let height = 0;
  let flakes = [];

  const bar = document.querySelector('[data-j5-holiday-bar]');
  const barToggle = bar ? bar.querySelector('[data-j5-toggle-snow]') : null;
  const fallback = document.createElement('button');
  fallback.type = 'button';
  fallback.className = 'j5-xmas-control';
  hero.append(fallback);
  const controls = [barToggle, fallback].filter(Boolean);

  function renderControls() {
    for (const button of controls) {
      button.setAttribute('aria-pressed', String(snowOn));
      button.textContent = snowOn ? 'Snow: on' : 'Snow: off';
    }
    // The in-hero switch only shows when the bar's own switch is not on screen.
    fallback.hidden = !!(barToggle && barToggle.getClientRects().length);
    canvas.hidden = !snowOn;
    hero.classList.toggle('j5-xmas-quiet', !snowOn);
  }
  function newFlake() {
    const depth = Math.random() ** 1.6;
    return {
      x: Math.random() * width, y: Math.random() * height,
      radius: .65 + depth * 2.05, alpha: .31 + depth * .45, speed: 12 + depth * 31,
      sway: 3 + depth * 8, phase: Math.random() * Math.PI * 2
    };
  }
  function sizeScene() {
    width = hero.clientWidth;
    height = hero.clientHeight;
    const density = Math.min(window.devicePixelRatio || 1, 1.5);
    canvas.width = Math.round(width * density);
    canvas.height = Math.round(height * density);
    if (ctx) ctx.setTransform(density, 0, 0, density, 0, 0);
    flakes = Array.from({ length: Math.min(110, Math.round(width * height / 6900)) }, newFlake);
    sizeGarland();
    renderControls();
  }
  function draw(time) {
    frame = requestAnimationFrame(draw);
    if (lastTime && time - lastTime < 32) return;
    const dt = lastTime ? Math.min((time - lastTime) / 1000, .08) : 0;
    lastTime = time;
    ctx.clearRect(0, 0, width, height);
    for (const flake of flakes) {
      flake.y += dt * flake.speed;
      flake.x += dt * (5 + flake.sway * Math.sin(time * .00065 + flake.phase));
      if (flake.y > height + 5) { flake.y = -5; flake.x = Math.random() * width; }
      if (flake.x > width + 4) flake.x = -4;
      ctx.fillStyle = 'rgba(244,248,255,' + flake.alpha + ')';
      ctx.beginPath();
      ctx.ellipse(flake.x, flake.y, flake.radius * .83, flake.radius, -.2, 0, Math.PI * 2);
      ctx.fill();
    }
  }
  function syncAnimation() {
    cancelAnimationFrame(frame);
    lastTime = 0;
    hero.toggleAttribute('data-offscreen', !inView || document.hidden);
    if (ctx && snowOn && inView && !document.hidden) frame = requestAnimationFrame(draw);
  }

  for (const button of controls) button.addEventListener('click', () => {
    snowOn = !snowOn;
    choice = snowOn ? 'on' : 'off';
    try { localStorage.setItem(snowKey, choice); } catch (e) { /* Storage is optional. */ }
    renderControls();
    syncAnimation();
  });
  const dismiss = bar ? bar.querySelector('[data-j5-hide-bar]') : null;
  if (dismiss) dismiss.addEventListener('click', () => {
    bar.hidden = true;
    try { sessionStorage.setItem(barKey, 'off'); } catch (e) { /* Storage is optional. */ }
    renderControls();
  });
  reduced.addEventListener('change', () => {
    snowOn = !reduced.matches && choice !== 'off';
    renderControls();
    syncAnimation();
  });
  document.addEventListener('visibilitychange', syncAnimation);
  new ResizeObserver(sizeScene).observe(hero);
  new IntersectionObserver(([entry]) => {
    inView = entry.isIntersecting;
    syncAnimation();
  }).observe(hero);
  sizeScene();
  syncAnimation();
})();
