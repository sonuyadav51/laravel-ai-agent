<?php

namespace SonuYadav\AiAgent\Support;

/** What a tool returns to the model. Keep it short: ids and one-line summaries, not whole records. */
final class ToolResult
{
    public function __construct(public readonly string $content, public readonly bool $isError = false, public readonly array $data = []) {}

    public static function ok(string $content, array $data = []): self
    {
        return new self($content, false, $data);
    }

    /** An error the model can fix: say what was wrong and how to call the tool correctly. */
    public static function error(string $problem, string $howToFix = ''): self
    {
        return new self(trim($problem.' '.$howToFix), true);
    }
}
