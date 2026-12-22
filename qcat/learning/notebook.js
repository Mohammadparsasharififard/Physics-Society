'use strict';
const axes = {
  hooke: ['تغییر طول (m)', 'نیرو (N)', 'N/m'],
  ohm: ['جریان (A)', 'ولتاژ (V)', 'Ω'],
  density: ['حجم (cm³)', 'جرم (g)', 'g/cm³'],
  motion: ['زمان (s)', 'سرعت (m/s)', 'm/s²']
};
const series = Object.fromEntries(Object.keys(axes).map(key => [key, []]));
const experiment = document.getElementById('experiment');
const measure = document.getElementById('measurement');
const save = document.getElementById('save-data');
const fa = new Intl.NumberFormat('fa-IR', {maximumSignificantDigits: 6});
function refreshNotebook() {
  const [xLabel, yLabel, unit] = axes[experiment.value];
  for (const id of ['x-label','th-x']) document.getElementById(id).textContent = xLabel;
  for (const id of ['y-label','th-y']) document.getElementById(id).textContent = yLabel;
  const points = series[experiment.value];
  const body = document.getElementById('measurements');
  body.replaceChildren();
  for (const [index, [x, y]] of points.entries()) {
    const row = body.insertRow();
    row.insertCell().textContent = fa.format(x);
    row.insertCell().textContent = fa.format(y);
    const remove = document.createElement('button');
    remove.type = 'button';
    remove.textContent = 'حذف';
    remove.setAttribute('aria-label', 'حذف اندازه‌گیری ' + fa.format(index+1));
    remove.addEventListener('click', () => { points.splice(index, 1); refreshNotebook(); measure.elements.x.focus(); });
    row.insertCell().append(remove);
  }
  save.disabled = points.length === 0;
  const mean = dim => points.reduce((sum,p) => sum + p[dim] / points.length, 0);
  const mx = mean(0), my = mean(1);
  const xx = points.reduce((s,p) => s + (p[0]-mx)**2, 0);
  const xy = points.reduce((s,p) => s + (p[0]-mx)*(p[1]-my), 0);
  const slope = xy / xx;
  document.getElementById('regression').textContent = Number.isFinite(slope)
    ? 'شیب خط برازش: ' + fa.format(slope) + ' ' + unit
    : 'برای برازش خط، دست‌کم دو مقدار متفاوت روی محور اول ثبت کنید.';
}
experiment.addEventListener('change', refreshNotebook);
measure.addEventListener('submit', event => {
  event.preventDefault();
  const values = [measure.elements.x.valueAsNumber, measure.elements.y.valueAsNumber];
  if (!values.every(Number.isFinite)) return;
  series[experiment.value].push(values);
  measure.reset(); refreshNotebook(); measure.elements.x.focus();
});
save.addEventListener('click', () => {
  const rows = [axes[experiment.value].slice(0,2), ...series[experiment.value]];
  const file = new Blob(['\uFEFF', rows.map(row => row.join(',')).join('\r\n')], {type:'text/csv;charset=utf-8'});
  const url = URL.createObjectURL(file);
  const anchor = document.createElement('a');
  anchor.href = url; anchor.download = experiment.value + '.csv'; anchor.click();
  setTimeout(() => URL.revokeObjectURL(url), 1000);
});
const sensor = document.getElementById('sensor');
const output = document.getElementById('sensor-output');
let sensing = false, timer = 0, prev = 0;
function stopSensor(message) {
  clearTimeout(timer);
  window.removeEventListener('devicemotion', updateSensor);
  sensing = false;
  sensor.textContent = 'شروع اندازه‌گیری';
  output.textContent = message;
}
function updateSensor(event) {
  const a = event.accelerationIncludingGravity;
  if (!a || ![a.x,a.y,a.z].every(Number.isFinite)) return;
  clearTimeout(timer);
  if (performance.now() - prev < 250) return;
  prev = performance.now();
  output.textContent = fa.format(Math.hypot(a.x,a.y,a.z)) + ' m/s²';
}
sensor.addEventListener('click', async () => {
  if (sensing) { stopSensor('اندازه‌گیری متوقف شد.'); return; }
  if (!window.isSecureContext || !window.DeviceMotionEvent) {
    stopSensor('سنسور در این مرورگر یا دستگاه قابل دسترس نیست.'); return;
  }
  sensor.disabled = true;
  try {
    if (typeof DeviceMotionEvent.requestPermission === 'function' && await DeviceMotionEvent.requestPermission() !== 'granted') {
      stopSensor('اجازهٔ دسترسی به سنسور داده نشد.'); return;
    }
    if (document.hidden) return;
    sensing = true; sensor.textContent = 'توقف اندازه‌گیری'; output.textContent = 'در انتظار دادهٔ حسگر…';
    window.addEventListener('devicemotion', updateSensor);
    timer = setTimeout(() => stopSensor('داده‌ای از حسگر دریافت نشد.'), 3000);
  } catch { stopSensor('دسترسی به سنسور ممکن نشد.'); }
  finally { sensor.disabled = false; }
});
document.addEventListener('visibilitychange', () => { if (document.hidden && sensing) stopSensor('اندازه‌گیری متوقف شد.'); });
window.addEventListener('pagehide', () => stopSensor('اندازه‌گیری متوقف شد.'));
refreshNotebook();
