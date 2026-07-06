# Onylogy Image Alt Text

Generate accurate image **alt text** — plus optional **caption, description and title** — for your entire WordPress Media Library using **free (or paid) AI vision models**. Bring your own API key. 100% free and open source.

<p>
  <img alt="Version" src="https://img.shields.io/badge/version-1.4.0-1a1a1a">
  <img alt="License" src="https://img.shields.io/badge/license-GPLv2%2B-1a1a1a">
  <img alt="Requires WordPress 5.8+" src="https://img.shields.io/badge/WordPress-5.8%2B-1a1a1a">
  <img alt="Requires PHP 7.4+" src="https://img.shields.io/badge/PHP-7.4%2B-1a1a1a">
</p>

## Why

Missing alt text hurts accessibility and image SEO. Existing plugins are credit- or
subscription-based. This one is genuinely free: you supply your own API key (most
supported providers have a generous free tier), and the plugin costs you nothing.

It writes into the **native** WordPress fields (`_wp_attachment_image_alt`, caption,
description, title) — exactly where you would type them by hand — so results work with
every SEO plugin, theme and screen reader, and remain even if you remove the plugin.

## Features

- **Bulk generate** across 10, 100 or 500+ images with a live progress bar and per-image preview cards.
- **Review mode** (approve/edit each) or **Auto mode** (save automatically), plus **auto-on-upload**.
- **Multiple fields** — Alt (on by default), Caption, Description, Title — generated in **one request per image**.
- **Per-field controls** — enable/disable, overwrite rule (only-if-empty vs always), max length, custom prompt.
- **Bring your own key (free or paid).** Groq (default), Google Gemini, OpenRouter (Qwen/Gemma/Llama), Mistral, Together.ai, OpenAI, Anthropic.
- **Automatic failover** across providers when one key is rate-limited or out of quota.
- **Activity log** with image previews and one-click **Revert**.
- **Guide & Limits** tab with an interactive capacity calculator.
- Monochrome, distraction-free UI that matches the WordPress admin. Fully internationalized.

## Installation

1. Download the latest `onylogy-image-alt-text.zip` from [Releases](../../releases).
2. In WordPress: **Plugins → Add New → Upload Plugin**, choose the zip, **Activate**.
3. Go to **Media → Alt Text (AI)**, pick a provider, paste a free API key, save.
4. Use **Bulk Generate**, the per-image buttons, or the Media list bulk action.

## Getting a free API key

Groq (the default) is fast and rarely rate-limited on its free tier:
<https://console.groq.com/keys>. The **AI & Performance** tab lists a “Get a free key”
link for every supported provider.

## Privacy

No data leaves your site until you configure a key and press Generate. When you do, the
selected image is sent to the AI provider **you** chose, using **your** key. Review that
provider’s privacy policy.

## Development

This repository is the plugin. Contents of the repo root are the plugin files. Dev-only
files (`.git`, `.github`, `.wordpress-org`, `README.md`, `.gitignore`, `.distignore`) are
excluded from the distributed zip.

Build a distributable zip from the parent directory:

```bash
cd ..
zip -r -X onylogy-image-alt-text.zip onylogy-image-alt-text \
  -x '*/.git/*' '*/.github/*' '*/.wordpress-org/*' '*/.obsidian/*' \
     '*/README.md' '*/.gitignore' '*/.distignore' '*.DS_Store'
```

## License

GPL-2.0-or-later. © 2026 Ehasanul Haque ([Onylogy Studio](https://onylogy.com)).
