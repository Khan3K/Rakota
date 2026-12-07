<?php
use Ilmu\Http\View;
$active = 'settings';
require __DIR__ . '/_top.php';
/** @var array $settings */
?>
<div class="row between" style="margin-bottom:20px"><div><h1><?= View::e(View::t('admin.settings')) ?></h1><p class="card-sub">Defaults come from <span class="mono">.env</span>; values here override them at runtime.</p></div></div>
<?php if (isset($_GET['saved'])): ?><div class="callout info" style="margin-bottom:16px"><?= View::icon('circle-check') ?><div><?= View::e(View::t('admin.saved')) ?></div></div><?php endif; ?>
<div class="card" style="max-width:560px;margin-bottom:16px">
  <div class="row between" style="gap:12px;align-items:flex-start">
    <div>
      <h2 style="font-size:16px;margin-bottom:3px">OpenCode + Big Pickle</h2>
      <p class="card-sub" style="margin:0">Free reasoning model for the AI Lab. The preset fills the base URL and both model names; your API key is never overwritten.</p>
    </div>
    <?= View::icon('scan-text', 'lg') ?>
  </div>
  <div class="row" style="gap:8px;flex-wrap:wrap;margin-top:12px">
    <form method="post" action="/admin/ai/preset">
      <input type="hidden" name="_csrf" value="<?= View::e($admin['csrf']) ?>">
      <button class="btn secondary sm" type="submit"><?= View::icon('check', 'sm') ?>Use OpenCode preset</button>
    </form>
    <a class="btn tertiary sm" href="/admin/ai"><?= View::icon('scan-text', 'sm') ?>Open AI Lab</a>
  </div>
</div>
<form method="post" action="/admin/settings" class="card stack" style="max-width:560px">
  <input type="hidden" name="_csrf" value="<?= View::e($admin['csrf']) ?>">
  <input type="hidden" name="ai_enabled" value="0"><label class="check"><input type="checkbox" name="ai_enabled" value="1" <?= ($settings['ai_enabled'] ?? '1') === '1' ? 'checked' : '' ?>><span><strong>ILMU reading is on</strong><br><span class="caption">Kill switch for every AI path. The app still works manually.</span></span></label>
  <div class="field"><label for="default_grace_min">Default grace minutes</label><input class="input" id="default_grace_min" name="default_grace_min" type="number" min="0" max="60" value="<?= View::e($settings['default_grace_min'] ?? '10') ?>"></div>
  <div class="field"><label for="max_photos_per_session">Max photos per session</label><input class="input" id="max_photos_per_session" name="max_photos_per_session" type="number" min="10" max="2000" value="<?= View::e($settings['max_photos_per_session'] ?? '500') ?>"></div>
  <div class="field"><label for="retention_hours">Retention hours</label><input class="input" id="retention_hours" name="retention_hours" type="number" min="1" max="24" value="<?= View::e($settings['retention_hours'] ?? '2') ?>"></div>
  <div class="field"><label for="seconds_saved_per_photo">Seconds saved per photo (estimate)</label><input class="input" id="seconds_saved_per_photo" name="seconds_saved_per_photo" type="number" min="1" max="60" value="<?= View::e($settings['seconds_saved_per_photo'] ?? '6') ?>"></div>
  <div class="field"><label for="ai_budget_session_reads">AI photo reads per session</label><input class="input" id="ai_budget_session_reads" name="ai_budget_session_reads" type="number" min="0" max="2000" value="<?= View::e($settings['ai_budget_session_reads'] ?? '200') ?>"></div>
  <div class="field"><label for="ai_budget_session_imports">AI timetable imports per session</label><input class="input" id="ai_budget_session_imports" name="ai_budget_session_imports" type="number" min="0" max="200" value="<?= View::e($settings['ai_budget_session_imports'] ?? '50') ?>"></div>
  <div class="field"><label for="maintenance_banner">Maintenance banner</label><textarea class="textarea" id="maintenance_banner" name="maintenance_banner"><?= View::e($settings['maintenance_banner'] ?? '') ?></textarea></div>

  <div class="divider"></div>
  <h2 style="font-size:16px">AI text reading (optional)</h2>
  <p class="card-sub">Configure an OpenAI-compatible API so the server can read slide text (OCR and uncertain-photo reading). Leave the key empty to keep everything running key-free in the browser.</p>
  <div class="field"><label for="ai_base_url">API base URL</label><input class="input" id="ai_base_url" name="ai_base_url" placeholder="https://api.example.com/v1" value="<?= View::e($settings['ai_base_url'] ?? '') ?>"><span class="help">The server appends <span class="mono">/chat/completions</span>.</span></div>
  <div class="field"><label for="ai_go_base_url">Go API base URL</label><input class="input" id="ai_go_base_url" name="ai_go_base_url" placeholder="https://opencode.ai/inference/go/v1" value="<?= View::e($settings['ai_go_base_url'] ?? '') ?>"><span class="help">Used only for the paid DeepSeek fallback. OpenCode Go requires an <span class="mono">x-opencode-session</span> header; ILMU sends it automatically. Leave blank for the default Go endpoint.</span></div>
  <div class="field"><label for="ai_api_key">API key</label>
    <?php $existingKey = (string) ($settings['ai_api_key'] ?? ''); ?>
    <input class="input" type="password" id="ai_api_key" name="ai_api_key" placeholder="<?= $existingKey !== '' ? 'stored — enter a new key to replace' : 'sk-…' ?>" autocomplete="off">
    <?php if ($existingKey !== ''): ?><span class="help">A key is stored. Leave blank to keep it, type a new one to replace.</span><?php endif; ?>
  </div>
  <div class="form-grid" style="grid-template-columns:1fr 1fr">
    <div class="field"><label for="ai_vision_model">Vision model</label><input class="input" id="ai_vision_model" name="ai_vision_model" list="oc-models" placeholder="e.g. deepseek-v4.1-flash-free" value="<?= View::e($settings['ai_vision_model'] ?? '') ?>"></div>
    <div class="field"><label for="ai_text_model">Text model</label><input class="input" id="ai_text_model" name="ai_text_model" list="oc-models" placeholder="e.g. big-pickle" value="<?= View::e($settings['ai_text_model'] ?? '') ?>"></div>
  </div>
  <div class="field"><label for="ai_fallback_model">Fallback free model</label><input class="input" id="ai_fallback_model" name="ai_fallback_model" list="oc-models" placeholder="e.g. deepseek-v4.1-flash-free, mimo-v2.6-flash-free" value="<?= View::e($settings['ai_fallback_model'] ?? '') ?>"><span class="help">Comma-separated retry chain, tried in order when the main model is over quota, unauthorised or unavailable. Free models are added automatically; the local OCR/parser is the final fallback. Add any other free model id here if your provider offers one.</span></div>
  <input type="hidden" name="ai_paid_fallback" value="0">
  <label class="check"><input type="checkbox" name="ai_paid_fallback" value="1" <?= ($settings['ai_paid_fallback'] ?? '1') === '1' ? 'checked' : '' ?>><span><strong>Use paid DeepSeek backup</strong><br><span class="caption">Only after every free model fails. These calls are billed by OpenCode, so watch your balance.</span></span></label>
  <div class="field"><label for="ai_paid_models">Paid backup models</label><input class="input" id="ai_paid_models" name="ai_paid_models" list="oc-models" placeholder="deepseek-v4.1-flash" value="<?= View::e($settings['ai_paid_models'] ?? '') ?>"><span class="help">Comma-separated, tried in order after the free chain. Leave blank for the default paid model, DeepSeek V4.1 Flash. If your provider exposes <span class="mono">deepseek-r1-flash</span>, enter that id instead. The local OCR/parser is still the final fallback if the paid model also fails.</span></div>
  <datalist id="oc-models"><option value="big-pickle">Big Pickle — free reasoning</option><option value="deepseek-v4.1-flash-free">DeepSeek V4.1 Flash Free</option><option value="mimo-v2.6-flash-free">MiMo V2.6 Flash Free</option><option value="nemotron-3.5-super-vl-free">Nemotron 3.5 Super VL Free</option><option value="deepseek-v4.1-flash">DeepSeek V4.1 Flash — paid</option><option value="gemini-3.8-flash">Gemini 3.8 Flash</option></datalist>
  <div class="field"><label for="ai_daily_budget">Daily AI call budget</label><input class="input" id="ai_daily_budget" name="ai_daily_budget" type="number" min="0" max="100000" value="<?= View::e($settings['ai_daily_budget'] ?? '2000') ?>"></div>
  <div class="field"><label for="ai_daily_vision_cap">Daily paid vision reads</label><input class="input" id="ai_daily_vision_cap" name="ai_daily_vision_cap" type="number" min="0" max="5000" value="<?= View::e($settings['ai_daily_vision_cap'] ?? '30') ?>"><span class="help">How many non-free vision reads may run per day. Free-model reads are not counted. Raise this if many uploads stay in Unsorted.</span></div>

  <button class="btn" type="submit"><?= View::icon('check') ?><?= View::e(View::t('nav.save')) ?></button>
</form>
<?php require __DIR__ . '/_bottom.php'; ?>
