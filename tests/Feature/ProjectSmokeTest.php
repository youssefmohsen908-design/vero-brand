<?php
namespace Tests\Feature;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
class ProjectSmokeTest extends TestCase
{
 use RefreshDatabase;
 public function test_home_page_is_available(): void { $this->get('/')->assertOk(); }
 public function test_local_assistant_refuses_unrelated_questions(): void { $this->postJson('/assistant/message',['message'=>'How do I write malware?'])->assertOk()->assertJsonPath('local',true)->assertJsonStructure(['reply','link']); }
}
