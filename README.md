<p align="center">
  <a href="https://wordpress.org/plugins/apirosite-assistant/"><img src=".wordpress-org/banner-1544x500.png" alt="Apiro Assistant" width="100%"></a>
</p>

# Apiro Assistant

**An AI chat widget that answers visitors from your own site.**

[![Plugin version](https://img.shields.io/wordpress/plugin/v/apirosite-assistant)](https://wordpress.org/plugins/apirosite-assistant/) [![Minimum WordPress version](https://img.shields.io/wordpress/plugin/wp-version/apirosite-assistant)](https://wordpress.org/plugins/apirosite-assistant/) [![Minimum PHP version](https://img.shields.io/wordpress/plugin/required-php/apirosite-assistant)](https://wordpress.org/plugins/apirosite-assistant/)

### [Get it on WordPress.org](https://wordpress.org/plugins/apirosite-assistant/)

Visitors ask the same things every day: opening hours, delivery, prices. The answers are usually on your site already. Apiro Assistant reads your pages and posts, then answers in a chat window that matches your design.

![The chat widget answering a visitor](.wordpress-org/screenshot-1.png)

## Features

- **Answers from your content.** One click adds your published pages and posts to the knowledge base. Add your own questions and answers by hand, or in bulk from text, CSV or JSON.
- **No API key needed to start.** Use the free service, or add your own Google Gemini key or any OpenAI-compatible provider.
- **You set the limits.** Choose allowed topics, blocked topics, tone, language and your own instructions.
- **Design it live.** Change the name, avatar, colours, size and welcome message with a live preview.
- **Nothing goes public by accident.** Visitors see the widget only after you press Publish.
- **Keys stay on the server.** They are encrypted in the database where OpenSSL is available, and never sent to visitors' browsers.

## Install

In WordPress, go to **Plugins > Add New Plugin**, search for **Apiro Assistant** and select **Install Now**. You can also download it from [WordPress.org](https://wordpress.org/plugins/apirosite-assistant/).

1. Install and activate the plugin.
2. Open **AI Chat** in the WordPress menu and follow the four setup steps.
3. Press **Publish** when you are happy with the answers.

Needs WordPress 6.0 or newer and PHP 8.0 or newer.

## Screenshots

<details>
<summary>See all screenshots</summary>

**The chat widget answering a visitor**

![The chat widget answering a visitor](.wordpress-org/screenshot-1.png)

**Setup in four steps**

![Setup in four steps](.wordpress-org/screenshot-2.png)

**Widget Designer with a live preview**

![Widget Designer with a live preview](.wordpress-org/screenshot-3.png)

**Knowledge Base**

![Knowledge Base](.wordpress-org/screenshot-4.png)

**AI Configuration**

![AI Configuration](.wordpress-org/screenshot-5.png)

</details>

## Good to know

Messages go to the AI service you choose. The free services, Pollinations.AI and OVHcloud AI Endpoints, are on by default. The full list, with terms and privacy links, is on the [plugin page](https://wordpress.org/plugins/apirosite-assistant/).

## Code

| Path | What it holds |
|---|---|
| `admin/` | Admin screens |
| `includes/` | Settings, AI providers, crawler, knowledge base and REST API |
| `public/` | The chat widget visitors see |
| `tests/` | PHPUnit tests |

Run the unit tests with [PHPUnit](https://phpunit.de/). They do not need a WordPress install.

```bash
phpunit -c phpunit.xml.dist
```

## Help and links

- [Support forum](https://wordpress.org/support/plugin/apirosite-assistant/)
- [Changelog](https://wordpress.org/plugins/apirosite-assistant/#developers)
- [Leave a review](https://wordpress.org/support/plugin/apirosite-assistant/reviews/#new-post)
- [Report a bug or suggest a change](https://github.com/fakhrul62/apirosite-assistant/issues)

## More Apiro plugins

- [Apiro Icons](https://wordpress.org/plugins/apiro-icons/): 28,000+ free icons in the Elementor icon picker
- [Apiro Auto SEO Metadata Filler](https://wordpress.org/plugins/apiro-auto-seo-metadata-filler/): fills empty Yoast SEO titles, descriptions and keyphrases
- [Apiro Product Sync for WooCommerce](https://wordpress.org/plugins/apirosync-product-sync-for-woocommerce/): imports supplier products and keeps prices and stock up to date

## License

[GPL-2.0-or-later](LICENSE).
