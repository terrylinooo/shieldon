<?php

declare(strict_types=1);

use Shieldon\Core\Clock\FrozenClock;
use Shieldon\Core\Storage\InMemoryEdgeStateRepository;
use Shieldon\Core\Storage\InMemoryLogRepository;
use Shieldon\Core\Storage\InMemoryRuleRepository;
use Shieldon\Core\Storage\InMemorySettingsRepository;

beforeEach(function () {
    $this->clock = new FrozenClock(1_700_000_000);
    $this->rules = new InMemoryRuleRepository($this->clock);
    $this->logs = new InMemoryLogRepository;
    $this->settings = new InMemorySettingsRepository;
    $this->edgeState = new InMemoryEdgeStateRepository;
});

describe('rules', fn () => ruleRepositoryContract());
describe('logs', fn () => logRepositoryContract());
describe('settings', fn () => settingsRepositoryContract());
describe('edge state', fn () => edgeStateRepositoryContract());
