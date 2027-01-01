<?php

namespace Tests\Feature;

use App\Models\Setting;

class FacebookLinksTest extends OfficeTestCase
{
    private function save(array $extra)
    {
        $this->actingAs($this->admin());
        $form = $this->get('/settings?tab=general');
        $form->assertOk();

        return $this->post('/settings/general', array_merge([
            'org_name' => setting('org_name'), 'president_name' => setting('president_name') ?: 'President', 'theme_color' => '#ea580c',
            'greeting_days_ahead' => 7, 'petition_prefix' => 'PET', 'petition_default_due_days' => 15, 'petition_closed_status' => 'closed',
            'photo_max_px' => 800, 'date_format' => 'd M Y', 'datetime_format' => 'd M Y, h:i A', 'per_page' => 25,
            'biodata_prefix' => 'BIO', 'biodata_max_file_mb' => 10,
        ], $extra));
    }

    public function test_pages_are_saved_and_shown_on_login_page_and_app(): void
    {
        $this->save(['facebook_links' => "BJP OBC Morcha | https://www.facebook.com/obc-demo\nfacebook.com/leader.demo", 'facebook_on_login' => 1, 'facebook_feed_on_dashboard' => 1])
            ->assertSessionHasNoErrors();
        $this->get('/')->assertSee('Latest on Facebook')->assertSee('plugins/page.php', false)->assertSee('timeline%2Cevents', false)->assertSee('Facebook updates');
        $this->get('/facebook')->assertOk()->assertSee('BJP OBC Morcha')->assertSee('Leader Demo');
        $this->actingAs($this->stateAdmin())->get('/facebook')->assertOk()->assertSee('BJP OBC Morcha');
        $this->actingAs($this->admin());
        auth()->logout();
        $this->get('/login')->assertOk()->assertSee('Follow us on Facebook')->assertSee('BJP OBC Morcha')
            ->assertSee('https://www.facebook.com/leader.demo', false);
        $this->getJson('/api/v1/branding')->assertJsonPath('facebook_links.0.name', 'BJP OBC Morcha')->assertJsonCount(2, 'facebook_links');
    }

    public function test_non_facebook_address_is_rejected_and_section_can_be_hidden(): void
    {
        $this->save(['facebook_links' => 'https://evil.example.com/page'])->assertSessionHasErrors('facebook_links');
        Setting::put('facebook_links', 'https://www.facebook.com/obc-demo');
        Setting::put('facebook_on_login', false);
        $this->get('/login')->assertDontSee('Follow us on Facebook');
    }

    public function test_share_link_without_name_gets_a_readable_name(): void
    {
        $this->assertSame('Facebook page', facebook_links('https://www.facebook.com/share/1G9XnyPTxB/')[0]['name']);
        $this->assertSame('BJP OBC Morcha', facebook_links('BJP OBC Morcha | https://www.facebook.com/share/1G9XnyPTxB/')[0]['name']);
        Setting::put('facebook_links', "BJP OBC Morcha | https://www.facebook.com/share/1G9XnyPTxB/\nLeader | https://www.facebook.com/leader.demo");
        $this->actingAs($this->admin())->get('/facebook')->assertOk()->assertSee("Posts can't be shown for this link", false)
            ->assertSee('href=https%3A%2F%2Fwww.facebook.com%2Fleader.demo', false);
    }

    public function test_tracking_and_post_parts_are_removed(): void
    {
        $l = facebook_links("BJP OBC Morcha | https://www.facebook.com/BJP4OBCMorcha?rdid=z9Io337kTXq8xyVv&share_url=https%3A%2F%2Fwww.facebook.com%2Fshare%2F1G9XnyPTxB%2F#\nAmarpal | https://www.facebook.com/100050271468352/posts/1775947717424260/?rdid=C2i3J8ldhUFZtAdn#\nhttps://m.facebook.com/profile.php?id=1000123&mibextid=abc");
        $this->assertSame('https://www.facebook.com/BJP4OBCMorcha', $l[0]['url']);
        $this->assertTrue($l[0]['embeddable']);
        $this->assertSame('https://www.facebook.com/100050271468352', $l[1]['url']);
        $this->assertSame('https://www.facebook.com/profile.php?id=1000123', $l[2]['url']);
    }
}
