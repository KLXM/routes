<?php

namespace Klxm\Routes;

/**
 * Policy for AI crawlers in the robots.txt of a website.
 *
 * Answer bots fetch pages when someone asks an AI assistant (ChatGPT search, Claude, Perplexity …) – blocking them
 * removes the website from AI answers. Training bots collect text for training models.
 */
enum AiCrawlers: string
{
    /** All allowed (default) – best visibility in AI answers */
    case Allow = 'allow';
    /** Training blocked, answer bots allowed */
    case Training = 'training';
    /** All AI bots blocked */
    case All = 'all';

    /** Bots that collect training data */
    public const array TRAINING_BOTS = ['GPTBot', 'ClaudeBot', 'anthropic-ai', 'Google-Extended', 'Applebot-Extended', 'CCBot',
        'Meta-ExternalAgent', 'Bytespider', 'cohere-training-data-crawler', 'Diffbot', 'Omgilibot', 'Amazonbot', 'PanguBot', 'Timpibot'];

    /** Bots that fetch pages for answers and searches of AI assistants */
    public const array ANSWER_BOTS = ['OAI-SearchBot', 'ChatGPT-User', 'Claude-SearchBot', 'Claude-User', 'PerplexityBot',
        'Perplexity-User', 'DuckAssistBot', 'MistralAI-User', 'Meta-ExternalFetcher', 'Gemini-Deep-Research'];

    /** @return list<string> bots that get `Disallow: /` */
    public function blocked(): array
    {
        return match ($this) {
            self::Allow => [],
            self::Training => self::TRAINING_BOTS,
            self::All => [...self::TRAINING_BOTS, ...self::ANSWER_BOTS],
        };
    }
}
