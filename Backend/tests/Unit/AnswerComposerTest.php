<?php

namespace Tests\Unit;

use App\Services\Chatbot\AnswerComposer;
use Tests\TestCase;

class AnswerComposerTest extends TestCase
{
    public function test_inventory_list_does_not_display_total_value(): void
    {
        $response = app(AnswerComposer::class)->inventoryList([
            'out_of_stock' => false,
            'low_stock' => false,
            'statuses' => [],
            'total' => 0,
            'total_quantity' => 0,
            'rows' => collect(),
        ]);

        $this->assertStringContainsString('• Total quantity: 0', $response);
        $this->assertStringNotContainsString('Total value', $response);
        $this->assertStringContainsString('• No inventory records match that request.', $response);
    }
}
