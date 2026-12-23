<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
?>
<div class="apiras-admin" data-page="crawl">
	<?php APIRAS_Admin::dashboard_header( __( 'Knowledge Base', 'apirosite-assistant' ), __( 'Scan your site content and manage the knowledge your AI chat can use.', 'apirosite-assistant' ) ); ?>
	<section class="apiras-card">
		<h2><?php esc_html_e( 'Crawl Site', 'apirosite-assistant' ); ?></h2>
		<p><?php esc_html_e( "Scan your site's pages and posts to build the knowledge base.", 'apirosite-assistant' ); ?></p>
		<div class="apiras-status-summary" id="apiras-status-summary" hidden>
			<div class="apiras-status-row" id="apiras-crawl-summary-row" hidden>
				<span class="apiras-status-label"><?php esc_html_e( 'Last crawled:', 'apirosite-assistant' ); ?></span>
				<span id="apiras-last-crawled-at"></span>
				<span id="apiras-last-crawled-counts" class="apiras-note"></span>
			</div>
			<div class="apiras-status-row" id="apiras-train-summary-row" hidden>
				<span class="apiras-status-label"><?php esc_html_e( 'Last trained:', 'apirosite-assistant' ); ?></span>
				<span id="apiras-last-trained-at"></span>
				<span id="apiras-last-trained-counts" class="apiras-note"></span>
			</div>
			<div class="apiras-inline-status is-error" id="apiras-stale-banner" hidden></div>
			<div class="apiras-inline-status is-error" id="apiras-last-train-error" hidden></div>
		</div>
		<button class="apiras-button apiras-button-primary" id="apiras-start-crawl"><?php esc_html_e( 'Crawl Site', 'apirosite-assistant' ); ?></button>
		<button class="apiras-button apiras-button-secondary" id="apiras-start-train"><?php esc_html_e( 'Train Site', 'apirosite-assistant' ); ?></button>
		<p class="apiras-note"><?php esc_html_e( 'Training creates a site summary and, when a Google Gemini key is configured, semantic search embeddings.', 'apirosite-assistant' ); ?></p>
		<div class="apiras-progress" hidden><span></span></div>
		<div class="apiras-log" id="apiras-crawl-log" hidden></div>
		<div class="apiras-inline-status" id="apiras-crawl-status"></div>
	</section>
	<section class="apiras-card">
		<h2><?php esc_html_e( 'Add Custom Knowledge', 'apirosite-assistant' ); ?></h2>
		<form id="apiras-custom-knowledge-form">
			<label><?php esc_html_e( 'Title or question', 'apirosite-assistant' ); ?><input type="text" name="title" required></label>
			<label><?php esc_html_e( 'Answer or fact', 'apirosite-assistant' ); ?><textarea name="content" rows="4" required></textarea></label>
			<button type="submit" class="apiras-button apiras-button-primary"><?php esc_html_e( 'Add Knowledge', 'apirosite-assistant' ); ?></button>
			<div class="apiras-inline-status" id="apiras-custom-knowledge-status"></div>
		</form>
	</section>
	<section class="apiras-card">
		<h2><?php esc_html_e( 'Bulk Add Knowledge', 'apirosite-assistant' ); ?></h2>
		<p class="apiras-note"><?php esc_html_e( 'Add multiple questions and answers at once. Use one of the methods below.', 'apirosite-assistant' ); ?></p>
		<div class="apiras-bulk-tabs">
			<button type="button" class="apiras-bulk-tab active" data-tab="paste"><?php esc_html_e( 'Paste Text', 'apirosite-assistant' ); ?></button>
			<button type="button" class="apiras-bulk-tab" data-tab="csv"><?php esc_html_e( 'Upload CSV', 'apirosite-assistant' ); ?></button>
			<button type="button" class="apiras-bulk-tab" data-tab="json"><?php esc_html_e( 'Upload JSON', 'apirosite-assistant' ); ?></button>
		</div>
		<div class="apiras-bulk-panel active" data-panel="paste">
			<p class="apiras-note" style="margin-top:16px;"><?php esc_html_e( 'Enter one Q&A pair per line. Separate question and answer with ||| (three pipes). Example:', 'apirosite-assistant' ); ?></p>
			<pre class="apiras-code-block">What are your hours?|||We are open Monday-Friday, 9am-5pm.
How do I contact you?|||Email us at hello@example.com or call 555-1234.</pre>
			<textarea id="apiras-bulk-paste" rows="8" placeholder="<?php esc_attr_e( 'Paste your Q&A pairs here...', 'apirosite-assistant' ); ?>"></textarea>
		</div>
		<div class="apiras-bulk-panel" data-panel="csv">
			<p class="apiras-note" style="margin-top:16px;"><?php esc_html_e( 'Upload a CSV file with columns: title, content. The first row can be a header.', 'apirosite-assistant' ); ?></p>
			<div class="apiras-file-upload-row">
				<input type="file" id="apiras-bulk-csv" accept=".csv,text/csv">
				<label for="apiras-bulk-csv" class="apiras-file-label"><?php esc_html_e( 'Choose CSV File', 'apirosite-assistant' ); ?></label>
				<span class="apiras-file-name" id="apiras-csv-file-name"><?php esc_html_e( 'No file chosen', 'apirosite-assistant' ); ?></span>
			</div>
		</div>
		<div class="apiras-bulk-panel" data-panel="json">
			<p class="apiras-note" style="margin-top:16px;"><?php esc_html_e( 'Upload a JSON file with an array of objects containing "title" and "content". Example:', 'apirosite-assistant' ); ?></p>
			<pre class="apiras-code-block">[{"title":"What are your hours?","content":"We are open Monday-Friday, 9am-5pm."},{"title":"How do I contact you?","content":"Email us at hello@example.com."}]</pre>
			<div class="apiras-file-upload-row">
				<input type="file" id="apiras-bulk-json" accept=".json,application/json">
				<label for="apiras-bulk-json" class="apiras-file-label"><?php esc_html_e( 'Choose JSON File', 'apirosite-assistant' ); ?></label>
				<span class="apiras-file-name" id="apiras-json-file-name"><?php esc_html_e( 'No file chosen', 'apirosite-assistant' ); ?></span>
			</div>
		</div>
		<button type="button" class="apiras-button apiras-button-primary" id="apiras-bulk-submit" disabled style="margin-top:16px;min-height:0;"><?php esc_html_e( 'Bulk Add Knowledge', 'apirosite-assistant' ); ?></button>
		<div class="apiras-inline-status" id="apiras-bulk-status"></div>
	</section>
	<section class="apiras-card">
		<div class="apiras-card-head">
			<h2><?php esc_html_e( 'Knowledge Base', 'apirosite-assistant' ); ?></h2>
			<button class="apiras-button apiras-button-secondary" id="apiras-refresh-knowledge"><?php esc_html_e( 'Refresh', 'apirosite-assistant' ); ?></button>
		</div>
		<div id="apiras-knowledge-table"></div>
	</section>
</div>
