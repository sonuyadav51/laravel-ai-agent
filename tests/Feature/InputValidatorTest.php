<?php

namespace SonuYadav\AiAgent\Tests\Feature;

use PHPUnit\Framework\TestCase;
use SonuYadav\AiAgent\Support\InputValidator;

class InputValidatorTest extends TestCase
{
    public function test_reports_problems_the_model_can_fix(): void
    {
        $schema = ['type' => 'object', 'required' => ['email', 'qty'], 'additionalProperties' => false, 'properties' => [
            'email' => ['type' => 'string', 'maxLength' => 5],
            'qty' => ['type' => 'integer', 'minimum' => 1],
            'size' => ['enum' => ['S', 'M', 'L']],
            'tags' => ['type' => 'array', 'items' => ['type' => 'string']],
        ]];
        $this->assertSame([], InputValidator::validate($schema, ['email' => 'a@b.c', 'qty' => 2, 'size' => 'M', 'tags' => ['x']]));
        $errors = InputValidator::validate($schema, ['email' => 'too-long@x.y', 'qty' => 0, 'size' => 'XL', 'tags' => [1], 'extra' => true]);
        $this->assertContains('input.email must be at most 5 characters.', $errors);
        $this->assertContains('input.qty must be at least 1.', $errors);
        $this->assertContains('input.size must be one of: "S", "M", "L".', $errors);
        $this->assertContains('input.tags[0] must be string, got int.', $errors);
        $this->assertContains('input.extra is not allowed.', $errors);
        $this->assertContains('input.qty is required.', InputValidator::validate($schema, ['email' => 'a']));
    }
}
