=== Ozami AI Chatbot ===
Contributors: ozami
Tags: chatbot, ai chatbot, customer support, ai assistant, live chat
Requires at least: 6.3
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

AI chatbot for Claude, ChatGPT or Gemini that answers visitors from your own website content, and emails your support team when it can't answer.

== Description ==

**Ozami AI Chatbot** adds a chat bubble to your website that answers visitor questions using **only your own content**: your pages, posts, docs, FAQs and knowledge base.

Use the AI you already have: **Claude (Anthropic)**, **ChatGPT (OpenAI)** or **Gemini (Google)**.

When the bot can't find the answer, it never guesses. Instead it asks the visitor for their name, email and requirement, emails it to your support team (with the full chat transcript), and saves it in WordPress so nothing gets lost.

= Features =

* Answers only from your own content, so no made-up prices or policies.
* Works with Claude, ChatGPT or Gemini. Switch provider whenever you like.
* Setup wizard: one API key and you are running.
* Learns all your pages, posts and other public post types (docs, FAQs, products) in one click, and re-learns them when you edit.
* When it can't answer, the visitor fills in a short form. You get an email (Reply-To is the visitor) and the request is saved under Support Requests with the full chat.
* Write your own answers to common questions, and add suggested questions as buttons.
* Questions page: what visitors ask, what went unanswered, which answers got a thumbs down. A weekly summary email and a setup checklist are included.
* Choose your AI model from a list, or type a custom model ID.
* Leave out pages you don't want learned (login, cart, account).
* Set the bot name, welcome message, colour, position, extra instructions and match strictness.
* Replies in the visitor's language. Falls back to the live page for page-builder content.
* No jQuery on the front end, and the widget styles can't clash with your theme.
* API keys are encrypted, input is validated, requests are rate limited, and only links to your own site are clickable in chat.
* Privacy notice in the chat, privacy-policy text, and WordPress personal data export and erase support.
* Actions and filters for developers (listed below).

= Pro version =

Everything above is free. A separate **Ozami AI Chatbot Pro** add-on, sold on [ozami.com.au](https://ozami.com.au/), adds extra tools for busy websites, such as learning from PDF and Word files, an analytics dashboard and Slack alerts. See the **Pro** screen in the plugin menu for a comparison. The free plugin is complete on its own and never stops working.

= How it works =

1. Your content is split into small sections.
2. When a visitor asks a question, the most relevant sections are found with **smart search**: sections are matched by meaning, so the right page is found even when visitors use different words, or another language.
   * **ChatGPT and Gemini:** smart search is included with the same API key.
   * **Claude:** smart search uses an optional Voyage AI key (a separate service billed by Voyage AI). Without it, Claude turns the question into keywords and synonyms and the best-matching sections are found (keyword search).
3. Your chosen AI writes a short answer using only those sections, or tells the plugin it can't answer, which shows the contact form.

= What you need =

One API key from the AI provider you choose, pay-as-you-go, no monthly fee:

* **Claude** (Anthropic): plus an optional **Voyage AI** key for smart search (a separate service, billed by Voyage AI).
* **ChatGPT** (OpenAI): smart search included.
* **Gemini** (Google): smart search included.

Chat subscriptions (Claude.ai, ChatGPT Plus, Gemini apps) do not include API usage; API keys are billed separately. A setup wizard walks you through it in about 2 minutes.

= What does it cost? =

The plugin is free. You only pay the AI providers for what your visitors use, directly to them:

* **Claude:** with the recommended model (Claude Haiku 5.5), roughly **$0.30 per 1,000 visitor questions**.
* **ChatGPT:** with the recommended model (GPT-6 Luna), roughly **$0.30 per 1,000 visitor questions**, smart search included.
* **Gemini:** with the recommended model (Gemini 3.5 Flash-Lite), roughly **$1 per 1,000 visitor questions**, smart search included.
* **Voyage AI (optional, with Claude):** a separate service. Its pricing page lists free tokens, but an account with no payment method is limited to very few requests per minute, so a payment method is needed to build the knowledge base with it. A typical website uses very few tokens. Without it, the plugin uses keyword search.

Example: a site with 1,000 chatbot questions a month pays about $0.30 a month in total. Prices are set by the providers and may change; check their pricing pages.

== External services ==

**WordPress AI (WordPress 7.0+):** by default, chat requests go through the AI feature built into WordPress. The provider and key are set under Settings → Connectors, and requests go to whichever provider you connected there. You can instead choose "A key saved in this plugin" and use the services below directly. WordPress AI can't search by meaning, so the chatbot uses keyword search unless you add a Voyage AI key, or use your own ChatGPT or Gemini key.

This plugin connects to the AI service you choose (Anthropic, OpenAI or Google) and, optionally with Anthropic, to Voyage AI. Only the provider you select is used. No data is sent until you add your own API key.

**1. Voyage AI** (optional), https://www.voyageai.com/

Used only if you add a Voyage AI API key. Creates embeddings so the chatbot can find the parts of your website that are relevant to a question by meaning.

* **When:** if a Voyage key is saved, when you click "Build knowledge base", when a selected post is published or updated, each time a visitor sends a chat message, and once when you check a key in the setup wizard.
* **What is sent:** the text of your published content (title and sections of text) during indexing; the visitor's chat message when they ask a question; the word "test" when checking a key. Your Voyage API key is sent for authentication.
* **Endpoint:** https://api.voyageai.com/v1/embeddings
* Terms of Service: https://www.voyageai.com/tos
* Privacy Policy: https://www.voyageai.com/privacy

**2. Anthropic (Claude API)**: https://www.anthropic.com/

Used when "Claude" is the selected AI provider: to write the answer to the visitor's question and, when no Voyage AI key is used, to turn the question into search keywords.

* **When:** each time a visitor sends a chat message; and once when you check your key in the setup wizard (this lists available models and uses no tokens).
* **What is sent:** the visitor's message, up to the last 6 messages of the same chat, the relevant sections of your website content, your site name and URL, the bot name and your extra instructions. Your Anthropic API key is sent for authentication.
* **Endpoints:** https://api.anthropic.com/v1/messages and https://api.anthropic.com/v1/models
* Commercial Terms of Service: https://www.anthropic.com/legal/commercial-terms
* Privacy Policy: https://www.anthropic.com/legal/privacy

**3. OpenAI (ChatGPT API)**: https://openai.com/

Used when "ChatGPT" is the selected AI provider: to write the answer and to create embeddings for smart search.

* **When:** when you click "Build knowledge base", when a selected post is published or updated, each time a visitor sends a chat message, and once when you check your key in the setup wizard (this lists available models and uses no tokens).
* **What is sent:** the text of your published content during indexing; the visitor's message, up to the last 6 messages of the same chat, the relevant sections of your website content, your site name and URL, the bot name and your extra instructions. Requests are sent with "store: false" so conversations are not stored for later retrieval. Your OpenAI API key is sent for authentication.
* **Endpoints:** https://api.openai.com/v1/responses, https://api.openai.com/v1/embeddings and https://api.openai.com/v1/models
* Terms of Use: https://openai.com/policies/terms-of-use/
* Privacy Policy: https://openai.com/policies/privacy-policy/

**4. Google (Gemini API)**: https://ai.google.dev/

Used when "Gemini" is the selected AI provider: to write the answer and to create embeddings for smart search.

* **When:** when you click "Build knowledge base", when a selected post is published or updated, each time a visitor sends a chat message, and once when you check your key in the setup wizard (this lists available models and uses no tokens).
* **What is sent:** the text of your published content during indexing; the visitor's message, up to the last 6 messages of the same chat, the relevant sections of your website content, your site name and URL, the bot name and your extra instructions. Your Gemini API key is sent for authentication.
* **Endpoints:** https://generativelanguage.googleapis.com/v1beta/models/{model}:generateContent, ...:batchEmbedContents and https://generativelanguage.googleapis.com/v1beta/models
* Gemini API Terms of Service: https://ai.google.dev/gemini-api/terms
* Google Privacy Policy: https://policies.google.com/privacy

**Optional Ozami logo and "Powered by Ozami" link**: both are off by default and are two separate switches in the settings. If you turn on the logo, the chat header shows the Ozami logo (bundled with the plugin, not loaded from an external server). If you turn on the link, the chat window shows a small link to https://ozami.com.au/. No data is sent to Ozami.

Visitor contact details entered in the support form (name, email, phone, requirement) are **not** sent to these services. They are stored in your WordPress database and emailed to your support address using WordPress's own email function.

== Installation ==

1. Install and activate the plugin from **Plugins → Add New** (search "Ozami AI Chatbot"), or upload the zip.
2. Get an API key from the AI provider you want to use:
   * Claude: https://platform.claude.com → API Keys (add some credit under Billing). Optional: a Voyage AI key from https://dash.voyageai.com for smart search (billed by Voyage AI).
   * ChatGPT: https://platform.openai.com/api-keys (add some credit under Billing).
   * Gemini: https://aistudio.google.com/apikey
3. Go to **Ozami AI Chatbot**. The setup wizard opens: choose your AI provider, paste your key, choose your support emails and content, and click **Save & learn my website**. (You can skip the wizard and use the full settings page instead.)
4. Click **Send test email**. If it doesn't arrive (check spam), install an SMTP plugin such as WP Mail SMTP, many hosts block default WordPress email.
5. Click **Build knowledge base** and wait until it says Done.
6. Tick **Show chatbot on site** and save. Open your site in a private window to see the chat bubble.

== Frequently Asked Questions ==

= Which pages does the chatbot learn from? =

All your public pages, posts and other public content, plus your own answers. Use **Pages to leave out** to keep login, cart and account pages out of the knowledge base.

= Which AI provider should I choose? =

The one you already have an account with. All three work well for website support. ChatGPT and Gemini include smart search with one key; Claude uses an optional Voyage AI key for smart search. You can switch providers at any time: click "Build knowledge base" once after switching.

= With Claude, why are there two API keys? Do I need both? =

No, only the **Claude** key is required. Claude writes the answers. The **Voyage AI** key is optional and makes search smarter (it finds the right page even when visitors use different words). Voyage AI is a separate service: its pricing page lists free tokens, but an account with no payment method is limited to very few requests per minute, so add a payment method for normal use. A typical website uses very little. You can add it later at any time; the plugin will ask you to click "Build knowledge base" once.

= How good are answers without Voyage AI? =

Good for most support questions: Claude turns each question into keywords and synonyms before searching, so many differently-worded questions still find the right page. With Voyage AI, more questions are answered correctly instead of being sent to your support email, especially questions in other languages.

= Does my Claude Pro or ChatGPT Plus subscription cover the API? =

No. Chat subscriptions and API usage are billed separately by every provider. Create an API key and add a little credit in your provider's developer dashboard.

= How much will the API cost? =

It depends on traffic and the model you choose. With the default fast model, each question typically costs a fraction of a cent. You can set spending limits in your provider's dashboard.

= The bot sends too many questions to support. =

Lower **Match strictness** (for example to 0.30). If it answers off-topic questions, raise it (for example to 0.45). Also make sure your docs/FAQ post types are ticked and rebuild the knowledge base.

= I don't receive the support emails. =

Use **Send test email**. If it fails, install an SMTP plugin. Requests are always saved under **Ozami AI Chatbot → Support Requests** even if email fails.

= The chat bubble doesn't appear. =

Check that your API key is saved, that the knowledge base has been built, and that **Show chatbot on site** is ticked, then clear your page cache. The widget uses the WordPress REST API (/wp-json/), so make sure it isn't blocked by a security plugin.

= Which AI model should I choose? =

For support chat, the recommended (fastest, lowest-cost) model of each provider works well: **Claude Haiku 5.5** (with **voyage-4** for smart search), **GPT-6 Luna** or **Gemini 3.5 Flash-Lite**. Choose a larger model for harder questions (higher cost). If you change the Voyage model, click **Build knowledge base** again.

= What does "Match strictness" do? =

With smart search (Voyage AI with Claude, or OpenAI, or Gemini), every section of your content gets a similarity score against the visitor's question. Sections below the strictness value are ignored; if nothing is left, the visitor is offered the contact form straight away, without calling the AI. Higher = fewer but safer answers.

Each provider scores matches on its own scale, so each keeps its own value: recommended 0.30–0.45 for Voyage AI, 0.25–0.40 for OpenAI and 0.55–0.70 for Gemini. With Claude and no Voyage key the chatbot uses keyword search, where this setting is not used and the AI decides whether your content answers the question.

= Is it secure? =

What it does to keep your site safe:

* **API keys are encrypted** in the database (AES-256-GCM, using your site's secret keys from wp-config.php) and are never printed into the page source. Only administrators can reveal or copy them.
* **Daily usage limits** (Settings → Usage limits) stop bots from running up your AI bill or flooding your inbox. When a limit is reached, the AI is not called.
* **Per-visitor rate limiting**, a same-site check and a hidden spam-trap field protect the chat and contact form.
* **Strict input validation**: oversized or malformed requests are rejected before any processing.
* **Safe links**: only links to your own website are clickable in chat answers, so a manipulated answer can never show a clickable phishing link.
* All admin actions require an administrator and a security token (nonce); all database queries are prepared; all output is escaped.
* Deleting the plugin removes all of its data (on multisite: from every site).

If your site is behind a proxy or CDN that your server isn't configured for, use the `ozami_ai_client_ip` filter so rate limits use the real visitor IP.

Note: if you change the secret keys in wp-config.php, saved API keys can no longer be decrypted, just enter them again.

= How do I know if my AI account runs out of credit? =

If your AI provider refuses requests, for example the account ran out of credit, reached its spending limit, or the API key was deleted, the plugin:

* shows a clear warning on the WordPress Dashboard, the Plugins page and the plugin's screens, explaining the problem and linking to your provider's dashboard;
* emails your support address (at most once a day per problem; can be turned off under "Usage limits & alerts");
* offers visitors the contact form instead of an error, so no question is lost.

The warning disappears automatically once the chatbot works again. Prepaid credit does not reset by itself, top it up (or turn on auto-reload) in your provider's dashboard. The plugin's own daily limits reset at midnight in your site's time zone.

= Is it GDPR friendly? =

The chat shows a privacy notice with a link to your privacy policy, suggested policy text is added to **Settings → Privacy → Policy Guide**, and support requests can be exported or erased with WordPress's personal data tools. The plugin also keeps a list of visitor questions for 90 days (text only: no name, email or IP address) for the Questions page and the weekly summary email. You can turn this off or clear the list under **Questions** and **Usage limits & alerts**. Thumbs up/down ratings are stored with the question. The conversation is kept in the visitor's browser tab (session storage) so it survives a page refresh; it is removed when the tab is closed or the visitor chooses New chat, and the suggested policy text says so. You are responsible for your own privacy policy and for having appropriate agreements with the AI providers.

= Where can I get help? =

Post in the plugin's support forum on WordPress.org, or email info@ozami.com.au.

== Screenshots ==

1. The chat bubble answering a visitor from website content.
2. The contact form shown when the bot can't answer.
3. Settings screen and knowledge base builder.
4. Support Requests screen with search and filters.
5. A single support request with the full chat transcript.

== Developer hooks ==

* `ozami_ai_loaded` (action), plugin loaded; add-ons hook in here.
* `ozami_ai_sources` (filter), list of source keys to learn from.
* `ozami_ai_load_source` (filter), supply the title/url/text for a custom source key.
* `ozami_ai_search_results` (filter), adjust matched content before it is sent to Claude.
* `ozami_ai_system_prompt` (filter), modify the instructions sent to Claude.
* `ozami_ai_chat_response` (filter) and `ozami_ai_chat_completed` (action), after each chat message.
* `ozami_ai_lead_recipients` (filter) and `ozami_ai_lead_created` (action), support request handling.
* `ozami_ai_show_widget` and `ozami_ai_widget_config` (filters), control the front-end widget.
* `ozami_ai_client_ip` (filter), real visitor IP behind a proxy/CDN; `ozami_ai_visitor_chat_limit` and `ozami_ai_visitor_lead_limit` (filters), per-visitor rate limits.
* `ozami_ai_settings_rows` (action) and `ozami_ai_sanitize_settings` (filter), add settings fields.
* `ozami_ai_claude_models` and `ozami_ai_voyage_models` (filters), add models to the dropdowns.
* `ozami_ai_claude_request`, `ozami_ai_openai_request`, `ozami_ai_gemini_request` (filters), modify the request sent to each AI provider.
* `ozami_ai_openai_models`, `ozami_ai_gemini_models`, `ozami_ai_embedding_models` (filters), add models or change the smart-search model.
* `ozami_ai_is_pro` (filter), the Pro add-on returns true so the Pro screen shows its "active" state; `ozami_ai_pro_url` and `ozami_ai_pro_comparison` (filters), link and rows of the Pro screen.
* `ozami_ai_chat_logo` (filter), logo shown in the chat header when the optional Ozami credit is on.
* `ozami_ai_page_limit` (filter, default 0 = all pages), `ozami_ai_qa_limit` and `ozami_ai_starter_limit` (filters), most pages learned, own answers and suggested questions.
* `ozami_ai_visitor_daily_chat_limit` (filter), chat messages one visitor may send per day.

== Changelog ==

= 1.0.0 =
* Initial release: AI chatbot for Claude, ChatGPT or Gemini that answers from your own website content, with a knowledge base, own answers, suggested questions, contact form and support emails, Questions page with thumbs up/down, weekly summary, setup checklist and usage limits.

== Upgrade Notice ==

= 1.0.0 =
Initial release.
