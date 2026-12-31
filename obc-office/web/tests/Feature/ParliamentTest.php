<?php

namespace Tests\Feature;

use App\Models\ParliamentQuestion;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class ParliamentTest extends OfficeTestCase
{
    private function payload(array $over = []): array
    {
        return $over + ['house' => 'rajya_sabha', 'q_type' => 'zero_hour', 'status' => 'raised', 'session_name' => 'Winter Session 2026',
            'raised_on' => today()->toDateString(), 'ministry' => 'agriculture_farmers_welfare',
            'subject' => 'फसल बीमा दावों का निपटान', 'question_text' => 'किसानों के फसल बीमा दावे लंबित हैं। MSP पर खरीद भी सुनिश्चित हो।', 'keywords' => 'किसान, PMFBY'];
    }

    public function test_record_zero_hour_mention_with_attachment(): void
    {
        Storage::fake('local');
        $this->actingAs($this->admin())->post('/parliament', $this->payload(['documents' => [UploadedFile::fake()->create('notice.pdf', 50, 'application/pdf')]]))->assertRedirect();
        $q = ParliamentQuestion::first();
        $this->assertMatchesRegularExpression('/^PQ-\d{4}-\d{5}$/', $q->reference_no);
        $this->assertCount(1, $q->documents);
        $this->get(route('parliament.show', $q))->assertOk()->assertSee('फसल बीमा दावों का निपटान')->assertSee('notice.pdf');
        $this->get(route('parliament.documents.show', $q->documents->first()))->assertOk();
    }

    public function test_search_matches_all_words_in_hindi_english_and_ministry_name_with_highlight(): void
    {
        $this->actingAs($this->admin());
        $this->post('/parliament', $this->payload());
        $this->post('/parliament', $this->payload(['subject' => 'Railway halt near Gorakhpur', 'question_text' => 'Commuters need a halt.', 'ministry' => 'railways', 'keywords' => 'rail', 'q_type' => 'special_mention']));

        $this->get('/parliament?q='.urlencode('किसान MSP'))->assertSee('फसल बीमा दावों')->assertDontSee('Railway halt')->assertSee('<mark>MSP</mark>', false);
        $this->get('/parliament?q=gorakhpur')->assertSee('Railway halt')->assertDontSee('फसल बीमा दावों');
        $this->get('/parliament?q=Railways')->assertSee('Railway halt');                         // ministry label
        $this->get('/parliament?q='.urlencode('किसान railway'))->assertSee('No questions found'); // all words must match
        $this->get('/parliament?q_type=special_mention')->assertSee('Railway halt')->assertDontSee('फसल बीमा दावों');
    }

    public function test_voice_controls_are_on_search_and_text_fields(): void
    {
        $this->actingAs($this->admin());
        $this->get('/parliament')->assertSee('data-voice="#pq-search"', false)->assertSee('data-voice-submit', false)->assertSee('data-voice-lang', false);
        $this->get('/parliament/create')->assertSee('data-voice="#f-question"', false)->assertSee('data-voice="#f-answer"', false);
    }

    public function test_export_and_permissions(): void
    {
        $this->actingAs($this->admin())->post('/parliament', $this->payload());
        $this->assertStringContainsString('फसल बीमा दावों का निपटान', $this->get('/parliament/export')->streamedContent());
        $this->actingAs($this->stateAdmin())->get('/parliament')->assertForbidden();
    }

    public function test_api_search_and_detail(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post('/parliament', $this->payload());
        $token = $this->postJson('/api/v1/login', ['username' => $admin->username, 'password' => 'Secret123', 'device_name' => 't'])->json('token');
        $h = ['Authorization' => "Bearer $token", 'Accept' => 'application/json'];
        $id = $this->get('/api/v1/parliament?q='.urlencode('फसल बीमा'), $h)->assertOk()->assertJsonPath('data.0.type_label', 'Zero Hour')->json('data.0.id');
        $this->get('/api/v1/parliament?q=railway', $h)->assertOk()->assertJsonCount(0, 'data');
        $this->get("/api/v1/parliament/$id", $h)->assertOk()->assertJsonPath('ministry', 'Agriculture & Farmers Welfare');
    }
}
