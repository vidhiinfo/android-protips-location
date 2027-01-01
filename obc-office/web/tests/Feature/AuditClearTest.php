<?php

namespace Tests\Feature;

use App\Models\AuditLog;

class AuditClearTest extends OfficeTestCase
{
    public function test_super_admin_clears_all_or_old_entries_and_the_clearing_is_logged(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);
        AuditLog::query()->delete();
        AuditLog::create(['action' => 'create', 'detail' => 'old']);
        AuditLog::query()->update(['created_at' => now()->subDays(100)]);
        AuditLog::create(['action' => 'update', 'detail' => 'new']);

        $this->get('/audit')->assertOk()->assertSee('Clear audit log');
        $this->post('/audit/clear', ['older_than' => 'all', 'confirm' => 'yes'])->assertSessionHasErrors('confirm');
        $this->assertSame(2, AuditLog::count());

        $this->post('/audit/clear', ['older_than' => '90', 'confirm' => 'clear'])->assertRedirect('/audit');
        $this->assertSame(['new'], AuditLog::where('action', '!=', 'clear')->pluck('detail')->all());

        $this->post('/audit/clear', ['older_than' => 'all', 'confirm' => 'CLEAR'])->assertSessionHas('ok');
        $this->assertSame(1, AuditLog::count());
        $note = AuditLog::first();
        $this->assertSame('clear', $note->action);
        $this->assertSame($admin->id, $note->user_id);
        $this->assertStringContainsString('all entries', $note->detail);
    }

    public function test_others_cannot_clear(): void
    {
        $this->actingAs($this->stateAdmin());
        AuditLog::create(['action' => 'create']);
        $this->post('/audit/clear', ['older_than' => 'all', 'confirm' => 'CLEAR'])->assertForbidden();
        $this->assertGreaterThan(0, AuditLog::count());
    }
}
