<a class="learn-back" href="/lab">فهرست آزمایش‌ها</a>
<section class="learn-reader" id="learn-notebook">
  <h2>دفتر آزمایش</h2>
  <p>محورهای آزمایش را انتخاب کنید و جفت‌داده‌های اندازه‌گیری‌شده را وارد کنید. داده‌ها تا زمانی که این صفحه باز است در مرورگر می‌مانند.</p>
  <label>آزمایش<select id="experiment"><option value="hooke">قانون هوک</option><option value="ohm">قانون اهم</option><option value="density">چگالی</option><option value="motion">تغییر سرعت با زمان</option></select></label>
  <form class="learn-filter" id="measurement"><label><span id="x-label">تغییر طول (m)</span><input required type="number" step="any" name="x" dir="ltr"></label><label><span id="y-label">نیرو (N)</span><input required type="number" step="any" name="y" dir="ltr"></label><button>ثبت داده</button></form>
  <table><thead><tr><th id="th-x" scope="col">تغییر طول (m)</th><th id="th-y" scope="col">نیرو (N)</th><th scope="col">ویرایش</th></tr></thead><tbody id="measurements"></tbody></table>
  <p id="regression" role="status">برای برازش خط، دست‌کم دو مقدار متفاوت روی محور اول ثبت کنید.</p>
  <button id="save-data" type="button" disabled>دریافت داده‌ها (CSV)</button>
  <h3>سنسور شتاب گوشی</h3><p>این ابزار اندازهٔ بردار شتاب شامل گرانش را از حسگر دستگاه می‌خواند.</p>
  <button id="sensor" type="button">شروع اندازه‌گیری</button>
  <output id="sensor-output" dir="auto">سنسور خاموش است.</output>
  <noscript><p>برای ثبت اندازه‌گیری‌ها، جاوااسکریپت مرورگر لازم است.</p></noscript>
</section>
<script defer src="/qcat/learning/notebook.js"></script>
