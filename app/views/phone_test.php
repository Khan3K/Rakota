<?php
use Ilmu\Http\View;
?>
<main id="main" class="page page-medium stack">
  <div>
    <a class="btn tertiary" href="/"><?= View::icon('arrow-left', 'sm') ?>Back</a>
  </div>
  <h1>Phone metadata test</h1>
  <p class="card-sub" style="max-width:70ch">Pick up to 5 photos on this phone. The page reports which EXIF fields survive, whether the browser can decode the image, and how long compression takes. Nothing is uploaded or stored.</p>
  <section class="card">
    <label class="field">
      <span class="field-label">Choose photos</span>
      <input class="input" id="phone-files" type="file" accept="image/*" multiple>
      <span class="help">iPhone Safari and Android Chrome behave differently. Test the phones you will demo on.</span>
    </label>
    <div class="progress" style="margin-top:12px"><span id="phone-progress" style="width:0"></span></div>
  </section>
  <section class="card">
    <div class="card-head"><h2>Results</h2><button class="btn secondary sm" type="button" id="copy-results" hidden>Copy results</button></div>
    <div class="table-wrap">
      <table class="data" id="phone-results">
        <thead><tr><th>#</th><th>Type</th><th>DateTimeOriginal</th><th>Offset</th><th>Make / Model</th><th>Orientation</th><th>Decode</th><th class="r">Compress ms</th><th class="r">KB</th></tr></thead>
        <tbody><tr><td colspan="9" class="muted">No files tested yet.</td></tr></tbody>
      </table>
    </div>
    <pre class="tree-preview" id="phone-log" style="margin-top:12px;max-height:240px" hidden></pre>
  </section>
</main>
<?php $scripts = ['/assets/js/phonetest.js']; ?>
