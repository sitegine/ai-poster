# SG Gemini Blog Generator (Inline Snippet)

This snippet adds an “AI Blog Generator” meta box inside the WordPress post editor  
(Gutenberg + Classic). It uses **Google Gemini (gemini-2.5-flash)** to automatically
generate a blog **title + full SEO-friendly HTML post content** based on a topic
entered by the user.

## ✨ Features
- Meta box: “Generate Blog with AI”
- Enter any topic or brief
- Automatically fetches AI-generated title and content
- Inserts output directly into the Gutenberg or Classic editor
- Clean output: uses <p>, <h2>, <ul>, <li>, etc.
- Nonce-protected AJAX call
- Works with all modern WordPress setups

## 🔧 Requirements
- WordPress 5.8+
- PHP 7.4+
- Google Gemini API key (get one from https://ai.google.dev/)
- `gemini-2.5-flash` model enabled

## 📌 Installation
1. Get your Gemini API key.
2. Paste the entire PHP snippet into your theme’s `functions.php`  
   or create a small plugin file and drop the code inside.
3. Open **Posts → Add New**.
4. In the sidebar meta box, enter a topic.
5. Click **“Generate Blog with AI”**.

## ⚠ Security Note
If running in production, store your API key in `wp-config.php`:

```php
define('SG_GEMINI_API_KEY', 'your-key-here');
