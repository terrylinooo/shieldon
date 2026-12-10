<?php

declare(strict_types=1);

namespace Shieldon\Tests\Core\Fakes;

use Shieldon\Core\Contracts\FormPoster;

/**
 * Answers every post with a fixed reply and records what was posted.
 */
final class FakeFormPoster implements FormPoster
{
    /** @var list<array{string, array<string, string>}> */
    public array $posts = [];

    /**
     * @param  array<array-key, mixed>|null  $reply
     */
    public function __construct(public ?array $reply = ['success' => true]) {}

    public function post(string $url, array $fields): ?array
    {
        $this->posts[] = [$url, $fields];

        return $this->reply;
    }
}
