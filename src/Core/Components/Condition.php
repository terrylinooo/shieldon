<?php

declare(strict_types=1);

namespace Shieldon\Core\Components;

use InvalidArgumentException;
use Shieldon\Core\Enums\ConditionField;
use Shieldon\Core\Enums\ConditionOperator;
use Shieldon\Core\Http\RequestPath;
use Shieldon\Core\Inspection\Visitor;
use Shieldon\Core\Net\IpRange;

/**
 * One condition of a component built in the panel: a part of the request
 * (ConditionField), how it is compared (ConditionOperator) and with what,
 * and whether the outcome is turned around ($negate).
 *
 * The path compared is one reading of the request's (Visitor's
 * $normalizedPath or $routerPath; Component::matches() says which), and
 * a path value must be written resolved (decoded, without "//", ".",
 * ".." or a trailing "/"), so "/admin" cannot be walked around as
 * "/%61dmin" or "/admin/". "Starts with" stops at a
 * segment: "/webhooks" matches "/webhooks" and "/webhooks/github", not
 * "/webhooksevil". A GET condition also matches HEAD, which every
 * framework answers as a GET.
 *
 * There is no regular expression anywhere: a path is matched exactly, by
 * its start or by a pattern with "*" (Glob), and text by containing a
 * fragment, so no value can make a match backtrack. Values are plain
 * text of at most MAX_VALUE bytes, without control characters.
 */
final readonly class Condition
{
    public const MAX_VALUE = 512;

    /** The most "*" a path pattern may hold. */
    public const MAX_STARS = 8;

    public const HEADER_NAME = '/^[A-Za-z0-9-]{1,64}\z/';

    public const METHODS = ['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'];

    private const CONTROL = '/[\x00-\x1F\x7F]/';

    private ?IpRange $range;

    /**
     * @param  string  $value  What the request is compared with; empty for ConditionOperator::Present.
     * @param  string|null  $header  The header's name, for ConditionField::Header only.
     *
     * @throws InvalidComponent when the condition does not fit, naming the field at fault.
     */
    public function __construct(
        public ConditionField $field,
        public ConditionOperator $operator,
        public string $value = '',
        public ?string $header = null,
        public bool $negate = false,
    ) {
        if (! in_array($operator, $field->operators(), true)) {
            throw new InvalidComponent(sprintf('A %s condition cannot use "%s".', $field->value, $operator->value), 'operator');
        }

        if ($field === ConditionField::Header) {
            if ($header === null || preg_match(self::HEADER_NAME, $header) !== 1) {
                throw new InvalidComponent('A header condition needs a header name of letters, digits and "-" (at most 64).', 'header');
            }
        } elseif ($header !== null) {
            throw new InvalidComponent(sprintf('Only a header condition takes a header name, not a %s one.', $field->value), 'header');
        }

        $this->range = $this->check();
    }

    /**
     * @param  array<array-key, mixed>  $data  {field, operator, value?, header?, negate?}
     *
     * @throws InvalidComponent when it does not fit.
     */
    public static function fromArray(array $data): self
    {
        $field = is_string($data['field'] ?? null) ? ConditionField::tryFrom($data['field']) : null;
        $operator = is_string($data['operator'] ?? null) ? ConditionOperator::tryFrom($data['operator']) : null;

        if ($field === null) {
            throw new InvalidComponent('Choose what the condition reads: path, method, header, user_agent or ip.', 'field');
        }

        if ($operator === null) {
            throw new InvalidComponent('Choose how the condition compares.', 'operator');
        }

        $value = $data['value'] ?? '';
        $header = $data['header'] ?? null;
        $negate = $data['negate'] ?? false;

        if (! is_string($value)) {
            throw new InvalidComponent('The value must be text.', 'value');
        }

        if ($header !== null && ! is_string($header)) {
            throw new InvalidComponent('The header name must be text.', 'header');
        }

        if (! is_bool($negate)) {
            throw new InvalidComponent('"negate" must be true or false.', 'negate');
        }

        return new self($field, $operator, $value, $header === '' ? null : $header, $negate);
    }

    /**
     * @return array{field: string, operator: string, value: string, header: string|null, negate: bool}
     */
    public function toArray(): array
    {
        return [
            'field' => $this->field->value,
            'operator' => $this->operator->value,
            'value' => $this->value,
            'header' => $this->header,
            'negate' => $this->negate,
        ];
    }

    /**
     * @param  string|null  $path  The reading of the path to compare; the resolved one ($normalizedPath) when null.
     */
    public function matches(Visitor $visitor, ?string $path = null): bool
    {
        return $this->holds($visitor, $path ?? $visitor->normalizedPath) !== $this->negate;
    }

    private function holds(Visitor $visitor, string $path): bool
    {
        return match ($this->field) {
            ConditionField::Path => match ($this->operator) {
                ConditionOperator::Prefix => $this->startsWith($path),
                ConditionOperator::Glob => Glob::matches($this->value, $path),
                default => $path === $this->value,
            },
            ConditionField::Method => $this->method(strtoupper($visitor->method)),
            ConditionField::Header => $this->text($visitor->header((string) $this->header)),
            ConditionField::UserAgent => $this->text($visitor->userAgent),
            ConditionField::Ip => $this->range !== null && $this->range->contains($visitor->ip),
        };
    }

    /**
     * Whether $path is the value's path or below it, segment by segment.
     * An empty segment right after it is not below it: to the router,
     * "/webhooks/" (an encoded "/") and "/webhooks//x" are other routes.
     */
    private function startsWith(string $path): bool
    {
        $length = strlen($this->value);

        return $this->value === '/'
            || $path === $this->value
            || (str_starts_with($path, $this->value.'/') && ($path[$length + 1] ?? '/') !== '/');
    }

    private function method(string $method): bool
    {
        return $method === $this->value || ($this->value === 'GET' && $method === 'HEAD');
    }

    private function text(?string $subject): bool
    {
        return match ($this->operator) {
            ConditionOperator::Present => $subject !== null && trim($subject) !== '',
            ConditionOperator::Contains => $subject !== null && stripos($subject, $this->value) !== false,
            default => $subject !== null && ($this->field === ConditionField::UserAgent
                ? strcasecmp($subject, $this->value) === 0
                : $subject === $this->value),
        };
    }

    /**
     * Check the value for the field and operator, and parse a range once.
     *
     * @throws InvalidComponent when the value does not fit.
     */
    private function check(): ?IpRange
    {
        if ($this->operator === ConditionOperator::Present) {
            if ($this->value !== '') {
                throw new InvalidComponent('A "present" condition takes no value.', 'value');
            }

            return null;
        }

        if (trim($this->value) === '' || strlen($this->value) > self::MAX_VALUE || preg_match(self::CONTROL, $this->value) === 1) {
            throw new InvalidComponent(sprintf('The value must be text of 1 to %d bytes, without control characters.', self::MAX_VALUE), 'value');
        }

        if ($this->field === ConditionField::Path) {
            if (! str_starts_with($this->value, '/')) {
                throw new InvalidComponent('A path starts with "/".', 'value');
            }

            $route = RequestPath::normalize($this->value);

            if ($route !== $this->value) {
                throw new InvalidComponent(sprintf(
                    'Write the path as the application sees it, decoded and without "//", ".", ".." or a trailing "/": %s',
                    $route,
                ), 'value');
            }

            if (substr_count($this->value, '*') > self::MAX_STARS) {
                throw new InvalidComponent(sprintf('A path pattern may hold at most %d "*".', self::MAX_STARS), 'value');
            }
        }

        if ($this->field === ConditionField::Method && ! in_array($this->value, self::METHODS, true)) {
            throw new InvalidComponent(sprintf('The method must be one of %s, in capitals.', implode(', ', self::METHODS)), 'value');
        }

        if ($this->field !== ConditionField::Ip) {
            return null;
        }

        try {
            return IpRange::parse($this->value);
        } catch (InvalidArgumentException $e) {
            throw new InvalidComponent($e->getMessage(), 'value', $e);
        }
    }
}
