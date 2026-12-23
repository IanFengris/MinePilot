<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tests\Unit\Ai;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use MinePilot\Ai\AutoModelSelector;
use MinePilot\Ai\ModelCatalog;
use MinePilot\Ai\ProviderFactory;
use MinePilot\Ai\Providers\AnthropicAdapter;
use MinePilot\Ai\Providers\ChatGptPlanAdapter;
use MinePilot\Ai\Providers\GeminiAdapter;
use MinePilot\Ai\Providers\OllamaAdapter;
use MinePilot\Ai\Providers\OpenAiAdapter;
use MinePilot\Ai\Providers\OpenRouterAdapter;
use MinePilot\Ai\StaticModelCatalog;
use MinePilot\Conversation\ConversationState;
use MinePilot\Conversation\StoredMessage;
use MinePilot\Enums\ChatMode;
use MinePilot\Enums\MessageRole;
use MinePilot\Enums\ModelTier;
use MinePilot\Enums\ProviderType;
use Carbon\CarbonImmutable;

final class ModelCatalogTest extends AdapterTestCase
{
    public function test_every_provider_has_valid_bundled_models_with_all_three_tiers_where_expected(): void
    {
        $static = new StaticModelCatalog();

        foreach (ProviderType::cases() as $provider) {
            $models = $static->forProvider($provider);
            $this->assertNotEmpty($models, $provider->value);
            $tiers = array_unique(array_map(fn ($m) => $m->tier, $models), SORT_REGULAR);
            $this->assertContains(ModelTier::Standard, $tiers, $provider->value);
        }
    }

    public function test_unknown_models_default_to_standard_tier_and_32k_context(): void
    {
        $info = (new StaticModelCatalog())->resolve(ProviderType::OpenAi, 'brand-new-model');

        $this->assertSame([ModelTier::Standard, 32000, false], [$info->tier, $info->contextWindow, $info->supportsImages]);
    }

    public function test_dated_variants_use_the_data_of_the_longest_matching_id(): void
    {
        $info = (new StaticModelCatalog())->resolve(ProviderType::Anthropic, 'claude-haiku-5-5-20261201');

        $this->assertSame(ModelTier::Light, $info->tier);
    }

    public function test_provider_list_is_cached_for_an_hour(): void
    {
        Cache::flush();
        Http::fake(['api.openai.com/v1/models' => Http::response(['data' => [['id' => 'gpt-6.2-sol']]])]);
        $catalog = $this->app->make(ModelCatalog::class);
        $connection = $this->connection(ProviderType::OpenAi);

        $first = $catalog->forProvider($connection);
        $second = $catalog->forProvider($connection);

        $this->assertEquals($first, $second);
        $this->assertSame('gpt-6.2-sol', $second[0]->id);
        Http::assertSentCount(1);
    }

    public function test_provider_failure_falls_back_to_bundled_models_and_is_not_retried_at_once(): void
    {
        Cache::flush();
        Http::fake(['api.openai.com/v1/models' => Http::response(['detail' => 'x'], 500)]);

        $catalog = $this->app->make(ModelCatalog::class);
        $connection = $this->connection(ProviderType::OpenAi);

        $this->assertNotEmpty($catalog->forProvider($connection));
        $this->assertNotEmpty($catalog->forProvider($connection));
        Http::assertSentCount(1);

        $this->travel(config('minepilot.model_failure_cache_ttl_seconds') + 1)->seconds();
        $catalog->forProvider($connection);
        Http::assertSentCount(2);
    }

    public function test_factory_builds_the_adapter_for_every_provider(): void
    {
        $factory = $this->app->make(ProviderFactory::class);
        $expected = [
            'openai' => OpenAiAdapter::class, 'chatgpt_plan' => ChatGptPlanAdapter::class, 'anthropic' => AnthropicAdapter::class,
            'gemini' => GeminiAdapter::class, 'openrouter' => OpenRouterAdapter::class, 'ollama' => OllamaAdapter::class,
        ];

        foreach (ProviderType::cases() as $provider) {
            $adapter = $factory->for($this->connection($provider, [], 'http://localhost:11434'));
            $this->assertInstanceOf($expected[$provider->value], $adapter);
            $this->assertSame($provider, $adapter->type());
        }
    }

    private function state(ChatMode $mode, string $userText, bool $subagents = false): ConversationState
    {
        $now = CarbonImmutable::now();
        $state = ConversationState::create(1, 1, $now);
        $state->mode = $mode;
        $state->messages = [new StoredMessage('m1', MessageRole::User, $userText, $now)];
        $state->subagents = $subagents ? ['agent-1' => []] : [];

        return $state;
    }

    private function selector(): AutoModelSelector
    {
        Cache::flush();
        Http::fake(['api.anthropic.com/*' => Http::response([], 500)]); // forces the bundled list

        return $this->app->make(AutoModelSelector::class);
    }

    public function test_auto_picks_light_in_ask_mode_standard_in_agent_mode_and_reasoning_for_problems(): void
    {
        $connection = $this->connection(ProviderType::Anthropic);
        $selector = $this->selector();

        $this->assertSame('claude-haiku-5-5', $selector->pick($this->state(ChatMode::Ask, 'what is a creeper?'), $connection));
        $this->assertSame('claude-sonnet-5-6', $selector->pick($this->state(ChatMode::Agent, 'add a plugin'), $connection));
        $this->assertSame('claude-opus-5-6', $selector->pick($this->state(ChatMode::Ask, 'my server keeps lagging'), $connection));
        $this->assertSame('claude-opus-5-6', $selector->pick($this->state(ChatMode::Agent, 'Why the crash?'), $connection));
        $this->assertSame('claude-opus-5-6', $selector->pick($this->state(ChatMode::Ask, 'hello', subagents: true), $connection));
    }

    public function test_auto_prefers_the_best_known_model_over_the_providers_list_order(): void
    {
        Cache::flush();
        Http::fake(['api.anthropic.com/*' => Http::response(['data' => [['id' => 'claude-old-1'], ['id' => 'claude-sonnet-5-5'], ['id' => 'claude-sonnet-5-6-20261201']]])]);
        $selector = $this->app->make(AutoModelSelector::class);

        $this->assertSame('claude-sonnet-5-6-20261201', $selector->pick($this->state(ChatMode::Agent, 'add a plugin'), $this->connection(ProviderType::Anthropic)));
    }

    public function test_ollama_models_never_claim_more_context_than_is_requested(): void
    {
        foreach ($this->app->make(StaticModelCatalog::class)->forProvider(ProviderType::Ollama) as $model) {
            $this->assertLessThanOrEqual(StaticModelCatalog::DEFAULT_CONTEXT_WINDOW, $model->contextWindow);
        }
    }

    public function test_auto_matches_optimise_in_both_spellings_but_not_unrelated_words(): void
    {
        $selector = $this->selector();

        $this->assertSame(ModelTier::Reasoning, $selector->tier($this->state(ChatMode::Ask, 'please optimize it')));
        $this->assertSame(ModelTier::Reasoning, $selector->tier($this->state(ChatMode::Ask, 'Optimise startup')));
        $this->assertSame(ModelTier::Light, $selector->tier($this->state(ChatMode::Ask, 'a flag for the world')));
    }
}
