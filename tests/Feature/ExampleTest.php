<?php
namespace Tests\Feature;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
class ExampleTest extends TestCase {
    use RefreshDatabase;
    public function test_login_page_is_accessible(): void {
        $this->get('/login')->assertStatus(200);
    }
}
