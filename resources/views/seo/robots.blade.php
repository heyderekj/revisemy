User-agent: *
Allow: /
Disallow: /r/
# A review's prompt is meant for the chat its owner pastes it into, so an
# agent that honours robots.txt can still open it. It is never indexed.
Allow: /r/*/prompt.md

# Explicitly allow major AI answer-engine crawlers (in addition to *).
# These are allowed by default; listed for clarity and future policy control.
User-agent: GPTBot
User-agent: OAI-SearchBot
User-agent: ChatGPT-User
User-agent: ClaudeBot
User-agent: Claude-Web
User-agent: PerplexityBot
User-agent: Google-Extended
User-agent: Applebot-Extended
User-agent: CCBot
Allow: /

# Link previews: these fetch a review link only when a person pastes it,
# and never index it (review pages also send noindex).
User-agent: Slackbot-LinkExpanding
User-agent: Twitterbot
User-agent: facebookexternalhit
User-agent: LinkedInBot
User-agent: Discordbot
Allow: /

Sitemap: {{ rtrim(config('app.url'), '/') }}/sitemap.xml

# For language models and agents:
# {{ rtrim(config('app.url'), '/') }}/llms.txt
# {{ rtrim(config('app.url'), '/') }}/llms-full.txt
# MCP server card: {{ rtrim(config('app.url'), '/') }}/.well-known/mcp/server-card.json
