<?php

namespace SonuYadav\AiAgent\Tools;

use SonuYadav\AiAgent\Contracts\Tool;
use SonuYadav\AiAgent\Support\Risk;

/** Sensible defaults: read-only, and a generic preview. Override what you need. */
abstract class BaseTool implements Tool
{
    public function risk(): Risk
    {
        return Risk::Read;
    }

    public function preview(array $input): string
    {
        return sprintf('Run %s with %s', $this->name(), json_encode($input, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }
}
