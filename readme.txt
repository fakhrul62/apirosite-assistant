=== Apiro Assistant – Site-Aware AI Chatbot & Local Knowledge Base ===
Contributors: fakhrulalam16
Tags: ai, chatbot, chat widget, knowledge base, customer support
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 1.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

An AI chat widget that answers visitors from your own pages and posts. Works without an API key, or with your own Gemini or OpenAI-compatible key.

== Description ==

Visitors ask the same things every day: opening hours, delivery, prices, how something works. The answers are usually on your site already. Apiro Assistant reads your pages and posts, then answers those questions in a chat window that matches your design.

= How it works =

1. **Choose the AI.** Start with the free service, or add your own Google Gemini key or any OpenAI-compatible provider.
2. **Read your site.** One click adds your published pages and posts to the knowledge base. Add your own questions and answers by hand, or in bulk from text, CSV or JSON.
3. **Design the widget.** Set the name, avatar, colours, size and welcome message, with a live preview.
4. **Publish.** Nothing is shown to visitors until you press Publish, and you can take it down again at any time.

= What you can control =

* **What it may talk about.** Set allowed topics, blocked topics, tone, language and your own instructions.
* **Where it appears.** Show it on every page or only some, hide it on others, or place it with the `[apiras]` shortcode.
* **What it knows.** Review, edit, delete or re-read any item in the knowledge base.

= Safety and privacy =

* API keys are encrypted in your database where OpenSSL is available, and are never sent to visitors' browsers.
* The chat is rate limited to reduce abuse, and repeated answers can be cached.
* The setup screen names the AI services your current settings use, so you know where messages go before you publish.
* "Powered by" text is optional and off by default.

AI can make mistakes. Test it with real questions before you publish, and only add content you trust to the knowledge base, because it shapes the answers. Do not add passwords or private personal data.

== External Services ==

To write an answer, the plugin sends the visitor's message, up to ten recent messages from the same chat, your instructions and the matching text from your knowledge base to an AI service. This starts when you publish the widget or test a provider. Training can also send knowledge-base text to the provider you chose. You decide which services are used under AI Chat > AI Configuration. **The free services are on by default** and can be turned off once another provider is set up. At least one must stay on.

Tell your visitors about this in your privacy policy, and get consent where the law requires it.

= Google Gemini =

Used only if you turn it on and add your key. Also used for semantic search over your knowledge base.

* Service: https://ai.google.dev/
* Terms: https://ai.google.dev/gemini-api/terms
* Privacy policy: https://policies.google.com/privacy

= Your own OpenAI-compatible provider =

Used only if you turn it on and enter an address and key. Data goes to the address you enter, under that provider's terms. For OpenAI:

* Service: https://openai.com/
* Terms: https://openai.com/policies/business-terms/
* Privacy policy: https://openai.com/policies/privacy-policy/

= Pollinations.AI =

The first free service. No account needed. On by default.

* Service: https://pollinations.ai/
* Terms: https://pollinations.ai/terms
* Privacy policy: https://pollinations.ai/privacy

= OVHcloud AI Endpoints =

The second free service, used if Pollinations.AI does not answer. No account needed. On by default.

* Service: https://www.ovhcloud.com/en/public-cloud/ai-endpoints/
* Terms: https://www.ovhcloud.com/en/terms-and-conditions/
* Privacy policy: https://www.ovhcloud.com/en/terms-and-conditions/privacy-policy/

== Installation ==

1. In WordPress, go to Plugins > Add New Plugin and search for "Apiro Assistant".
2. Install and activate it.
3. Open AI Chat in the menu and follow the four steps.
4. Press Publish when you are happy with the answers.

== Frequently Asked Questions ==

= Do I need an API key? =

No. The free services work without one. They are shared and have no uptime guarantee, so for a busy site add your own Google Gemini or OpenAI-compatible key.

= What does it cost? =

The plugin is free. If you add your own key, your AI provider may charge you for use.

= Can visitors see my API key? =

No. Keys stay on your server. Even your own settings screen only shows the last few characters.

= Does it read WooCommerce products? =

No. It reads pages and posts. You can add product answers by hand.

= Can I turn it off quickly? =

Yes. Open AI Chat > Setup & Publish and press Unpublish.

= Will it answer about anything? =

You can limit it with allowed topics, blocked topics and your own instructions. AI does not follow rules perfectly, so test it first.

== Screenshots ==

1. The chat widget answering a visitor from the site's own content.
2. Setup in four steps, with a clear publish button.
3. Widget Designer with a live preview.
4. Knowledge Base: everything the assistant knows, ready to edit.
5. AI Configuration: choose the free service or your own key.

== Changelog ==

= 1.1.0 =
* New: redesigned admin screens with one menu across all pages, and a new logo.
* New: the setup screen names the AI services that receive visitor messages.
* Fixed: publishing before setup was finished could cause an error instead of a message.
* Changed: this page and the suggested privacy text now list every AI service the plugin can use, including Google Gemini, and state that the free services are on by default.

= 1.0.6 =
* Security: Google and custom API keys are now stored only in encrypted form. Readable copies saved by earlier versions are removed automatically.
* Security: API keys are no longer included in the admin page source or settings API responses.

= 1.0.4 =
* Restored Bulk Add Knowledge UI and backend REST API capabilities.
* Restored Setup Wizard progress tracking, lock checks, and widget publishing controls.
* Re-introduced Q&A keyword relevance scoring filters and training status summary cards.
* Rebranded entire codebase UI, settings, requirements checks, and assets to Apiro Assistant.

= 1.0.3 =
* Updated plugin branding to Apiro Assistant.
* Streamlined admin setup and onboarding experience.
* Refined widget design and placement controls.
* Improved crawling, training, and knowledge base management.
* Enhanced AI response handling and fallback behavior.

= 1.0.1 =
* Updated plugin branding images and admin accent colors.

= 1.0.0 =
* Added explicit opt-in before external AI processing.
* Documented external providers, transmitted data, terms, and privacy policies.
* Added suggested privacy-policy text and updated WordPress compatibility metadata.

= 1.0.23 =
* Improved human handoff answers for visitors asking to talk to a real person, admin, owner, or support staff.

= 1.0.22 =
* Added Train Site workflow for AI-generated site summary.
* Added OpenAI embedding generation and semantic search retrieval.
* Added embeddings database table and streaming training progress.

= 1.0.21 =
* Improved fallback answer voice so local fallback speaks as the site instead of saying "Here is what I found."
* Tightened fallback confidence checks and filtered job/salary snippets from pricing answers.

= 1.0.20 =
* Added explicit AI mode selection.
* Shared OpenAI-compatible provider request helper.
* Added prompt override knowledge placeholder support.
* Added cache normalization and knowledge-version cache invalidation.
* Added token-budgeted knowledge injection and prompt-injection notice.
* Added optional attribution setting.

= 1.0.19 =
* Hardened API key handling and admin settings responses.
* Added encrypted OpenAI key storage and masked admin display.
* Moved deterministic knowledge extractors behind AI provider attempts.
* Added provider circuit breaker, reduced HTTP timeouts, fallback testing, and opt-in failure logging.
* Added custom knowledge entries, knowledge caching, large table warning, and cache cleanup cron.

= 1.0.18 =
* Improved chat widget opening animation and mobile placement.

= 1.0.17 =
* Added optional OpenAI key flow and knowledge text cleanup.

== Upgrade Notice ==

= 1.1.0 =
New admin design, and clearer information about which AI services receive chat messages.
