<?php

namespace Tests\Unit;

use App\Repositories\MenuRepository;
use App\Support\Status;
use PHPUnit\Framework\TestCase;

class OrderTransitionTest extends TestCase
{
    public function test_allowed_transitions_follow_sds(): void
    {
        $this->assertTrue(Status::canTransitionOrder('PENDING', 'PREPARING'));
        $this->assertTrue(Status::canTransitionOrder('PENDING', 'CANCELLED'));
        $this->assertTrue(Status::canTransitionOrder('PREPARING', 'READY'));
        $this->assertTrue(Status::canTransitionOrder('READY', 'DELIVERED'));
        $this->assertFalse(Status::canTransitionOrder('READY', 'CANCELLED'));
        $this->assertFalse(Status::canTransitionOrder('DELIVERED', 'PENDING'));
        $this->assertFalse(Status::canTransitionOrder('CANCELLED', 'PREPARING'));
    }

    public function test_search_keywords_contain_word_prefixes(): void
    {
        $keywords = MenuRepository::keywords('Honey Spiced Cake');

        $this->assertContains('ho', $keywords);
        $this->assertContains('honey', $keywords);
        $this->assertContains('cak', $keywords);
        $this->assertNotContains('h', $keywords);
    }
}
