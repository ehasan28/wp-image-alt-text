=== AltPilot – AI Alt Text Generator for Images & SEO ===
Contributors: onylogy
Tags: alt text, accessibility, seo, images, ai
Requires at least: 5.8
Tested up to: 7.0
Requires PHP: 7.4
Stable tag: 1.4.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Generate accurate image alt text for your whole Media Library using free (or paid) AI vision models. Bring your own API key. 100% free & open source.

== Description ==

AltPilot fills in the **Alternative Text** field for your images automatically, using an AI vision model that actually looks at each picture. It writes into the same native WordPress field you edit by hand — so results work everywhere (SEO plugins, screen readers, themes) and stay even if you remove the plugin.

**Key features**

* **Bulk generate** alt text — plus optional Caption, Description, and Title — for 10, 100, or 500+ images with a live progress bar.
* **Review mode** — see each suggestion and approve/edit before saving. Or **Auto mode** — generate and save automatically.
* **Overwrite protection** — only fill images that are missing alt text, or force regeneration for all.
* **Auto-on-upload** — new images get alt text the moment you upload them.
* **Bring your own key (free or paid).** Choose from many providers — Google Gemini, OpenRouter (Qwen, Gemma, Llama), Groq, Mistral, Together.ai, OpenAI, Anthropic — and paste a free-tier or paid key. Paid keys unlock higher-quality models.
* **SEO-optimized output** — concise, ~80–125 characters, no "image of" filler, context-aware using the image's title and filename.
* **Monochrome, distraction-free UI** that matches the WordPress admin.

This plugin makes **no external calls** until you configure a provider key and click Generate. Your key is stored in your own site's database (or a wp-config constant).

== Privacy & external services ==

When you generate text, the selected image is sent to the AI provider **you** configure, using **your** API key. No data is sent anywhere until you set a key and start generation. Review the privacy policy of your chosen provider (Google Gemini, OpenRouter, Groq, Mistral, Together.ai, OpenAI, or Anthropic).

== Installation ==

1. Upload the plugin ZIP via **Plugins → Add New → Upload Plugin**, then activate.
2. Go to **Media → Alt Text (AI)**.
3. Pick a provider, paste a free API key, and save.
4. Use **Bulk Generate**, the per-image button, or the Media list bulk action.

== Frequently Asked Questions ==

= Is it really free? =
Yes. The plugin is free and open source (GPL). You supply your own API key — most supported providers have a generous free tier, so you can run it at no cost.

= Where does the alt text get saved? =
Into the native `_wp_attachment_image_alt` field — exactly where WordPress stores alt text when you type it manually.

= Will it overwrite alt text I already wrote? =
Not by default. "Only if empty" mode skips images that already have alt text. You can switch to "Always regenerate" if you want.

= Can I use a paid model? =
Yes. Paste a paid key (e.g. OpenAI or Anthropic) and pick a premium model from the dropdown.

= Which providers are supported? =
Groq (default), Google Gemini, OpenRouter (Qwen, Gemma, Llama), Mistral, Together.ai, OpenAI and Anthropic. You bring your own key for any of them.

== Screenshots ==

1. Field Settings — enable Alt, Caption, Description and Title, each with its own overwrite rule, max length and prompt.
2. AI & Performance — choose a provider, paste your API key, and set the bulk pacing.
3. Bulk Generate — process the whole Media Library with a live progress bar and per-image preview cards.
4. Activity Log — every change with an image preview, the new value, the previous value, and one-click Revert.
5. Guide & Limits — quick guide and a capacity calculator for your provider's free tier.
6. Generate directly from the Media Library, per field.

== Changelog ==

= 1.4.1 =
* Renamed to "AltPilot" (slug: altpilot) to meet WordPress.org naming rules, which do not allow "WP" in a plugin name or slug.
* Plugin Check compliance pass: added "translators:" comments to every placeholder string, removed the discouraged load_plugin_textdomain() call, documented the admin-only meta query, and resolved template-scope variable warnings.

= 1.4.0 =
* New: "Guide & Limits" tab — a plain-language quick guide plus an interactive capacity calculator that estimates how many images you can process per minute and per day, and how long a batch takes, based on your provider's free-tier limits (editable, with Groq and Gemini presets).

= 1.3.0 =
* New: image thumbnails everywhere — the Bulk Generate results and the Activity Log now show a preview of each image, so you no longer identify images by ID alone.
* Activity Log now shows which field changed (Alt / Caption / Description / Title).
* API keys: replaced the checkbox with a clean "×" clear button inside the key field (fixes the stretched checkbox); typing a new key cancels a pending removal.
* Moved "Reset all settings" to the bottom of the Field Settings tab where it is easy to find.

= 1.2.1 =
* Fix: the Save all / Clear results bar (and Save all button) now truly hide when there are no results — a CSS rule was overriding the hidden state.
* Title is now a normal field card like Caption and Description (no separate "advanced" area); each optional field has a short explanatory note.
* New: remove a saved API key with a per-key "Remove" checkbox.
* New: "Reset all settings" button restores defaults and clears the activity log for a fresh-install experience.

= 1.2.0 =
* Reorganised settings into tabs: "Field Settings" (per-field), "AI & Performance" (provider, keys, pacing), plus Bulk Generate and Activity Log.
* Field Settings now group everything by field type — Alt, Caption, Description, then Title (advanced) — each with its own enable toggle, overwrite rule, max length and custom prompt.
* New: per-field max-length controls for Caption (default 160), Description (default 300) and Title (default 60), researched for SEO/readability; Alt stays at 90.
* New: helpful "?" tooltips on every setting.
* Saving one tab no longer affects settings on the other tab.

= 1.1.2 =
* Default provider is now Groq (fast, generous free tier). Gemini and the others remain available.
* Caption and Description are now OFF by default (Alt text only); enable them per site in Settings.
* Bulk results are grouped into a card per image so each image's fields are clearly separated.
* Media Library: a Generate control now appears for every enabled field (Alt, Caption, Description, Title), each with Use-in-field and Regenerate — matching the alt-text control.
* The Save all / Clear results bar sits above the list and only appears when there are results.

= 1.1.1 =
* Fix: the "Save all / Clear results" bar no longer appears until there are actual results (stale empty rows are cleared on load).
* Change: default alt-text max length is now 90 characters (existing sites on the old 125 default are migrated automatically).
* Clarified the bulk pacing settings and added a live "Waiting…/Batch pause…" status so you can see images are processed one at a time, not all at once.
* Guard against starting a second bulk run on top of a running one.

= 1.1.0 =
* New: generate Caption and Description in addition to Alt text — all enabled fields are produced in a single AI request per image (fewer requests, fewer rate limits).
* New: optional Title generation, off by default and kept in a separate "advanced" section (the Title normally mirrors the file name).
* New: per-field controls — enable/disable each field, its own overwrite mode (only-if-empty vs always), and its own custom prompt.
* Bulk results are now labelled per field; Save all and per-row controls work across fields.

= 1.0.2 =
* Fix: primary buttons were black-on-black (text only visible on hover).
* New: automatic failover across providers — if one key is rate-limited or out of quota, the next configured key is tried.
* New: bulk results now persist per browser; an unfinished run auto-resumes when you return to the tab; added Clear results, per-row remove, and Save all.
* New: Activity Log now has Revert (restore previous value) and Clear log.
* New: Media Library button now shows the suggestion in a field with "Use in Alt Text" (push) and Regenerate; respects Review/Auto mode.
* Fix: switching provider no longer sends the wrong provider's model; "insufficient quota" (e.g. OpenAI with no credit) is reported clearly instead of retrying forever.
* Fix: bulk pacing now honours the batch size and delay settings; failed rows show the real error message.

= 1.0.1 =
* Fix: fatal error on activation (settings class was not loaded during the activation hook).

= 1.0.0 =
* Initial release: bulk + single + on-upload alt text generation, multi-provider BYOK, review/auto modes, overwrite protection, activity log.

== Upgrade Notice ==

= 1.0.0 =
First release.
