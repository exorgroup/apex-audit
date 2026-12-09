<?php

use Apex\Audit\Models\ApexAudit;
use Apex\Audit\Models\ApexHistory;
use Apex\Audit\Services\AuditService;
use Apex\Audit\Services\HistoryService;
use Apex\Audit\Services\RollbackService;
use Apex\Audit\Tests\Fixtures\Invoice;
use Apex\Audit\Tests\Fixtures\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

function immutable(): void
{
    config()->set('apex.audit.audit.model_overrides.' . Invoice::class, ['rollbackable_actions' => []]);
}

function signedIn(): User
{
    $user = User::query()->create(['name' => 'Ann', 'email' => 'ann@example.test', 'password' => 'x']);
    test()->actingAs($user);

    return $user;
}

const DENIED = 'You do not have permission to rollback this action.';

function allowRollback(bool $allow = true): void
{
    Gate::define('apex.history.rollback', fn ($user, $history) => $allow);
}

describe('demo code', function () {
    it('creates no cars table', function () {
        expect(Schema::hasTable('cars'))->toBeFalse()
            ->and(Schema::hasTable('apex_audit'))->toBeTrue()
            ->and(Schema::hasTable('apex_history'))->toBeTrue();
    });
});

describe('writing entries', function () {
    it('writes an audit row and its linked history entry outside any request middleware', function () {
        $user = signedIn();
        $invoice = Invoice::query()->create(['number' => 'FN-1', 'total' => 100]);
        $invoice->update(['total' => 120]);

        $audit = ApexAudit::query()->where('action_type', 'update')->sole();
        $history = ApexHistory::query()->where('action_type', 'update')->sole();

        expect($history->audit_id)->toBe($audit->id)
            ->and($history->user_id)->toBe($user->id)
            ->and($history->user_name)->toBe('Ann')
            ->and($history->user?->is($user))->toBeTrue()
            ->and($history->field_changes['total'])->toMatchArray(['old' => 100, 'new' => 120])
            ->and($history->can_rollback)->toBeTrue();
    });

    it('signs entries so the model check and the command both verify them, and see tampering', function () {
        Invoice::query()->create(['number' => 'FN-1', 'total' => 100]);
        $audit = ApexAudit::query()->sole();

        expect($audit->verifySignature())->toBeTrue();
        $this->artisan('apex:audit-verify', ['--all' => true])->assertSuccessful();

        DB::table('apex_audit')->where('id', $audit->id)->update(['new_values' => json_encode(['number' => 'FN-1', 'total' => 1])]);

        expect($audit->fresh()->verifySignature())->toBeFalse();
        $this->artisan('apex:audit-verify', ['--all' => true])->assertFailed();
    });

    it('records a custom model event as a custom entry', function () {
        $invoice = Invoice::query()->create(['number' => 'FN-1', 'total' => 100]);
        config()->set('apex.audit.audit.model_overrides.' . Invoice::class, ['audit_events' => ['create', 'sent']]);

        app(\Apex\Audit\Observers\ApexAuditObserver::class)->logCustomModelEvent($invoice, 'sent');

        expect(ApexAudit::query()->where('action_type', 'sent')->value('event_type'))->toBe('custom');
    });
});

describe('immutable models (rollbackable_actions => [])', function () {
    it('writes their history as not rollbackable, and refuses rollback', function () {
        immutable();
        signedIn();
        allowRollback();
        $invoice = Invoice::query()->create(['number' => 'FN-1', 'total' => 100]);
        $invoice->update(['total' => 120]);
        $history = ApexHistory::query()->where('action_type', 'update')->sole();

        $result = app(RollbackService::class)->rollback($history->id);

        expect($history->can_rollback)->toBeFalse()
            ->and($history->rollback_data)->toBeNull()
            ->and($history->userCanRollback())->toBeFalse()
            ->and($result['technical_details'])->toBe('This action cannot be rolled back.')
            ->and($invoice->fresh()->total)->toBe(120);
    });

    it('refuses rollback of entries written before the model was made immutable', function () {
        signedIn();
        allowRollback();
        $invoice = Invoice::query()->create(['number' => 'FN-1', 'total' => 100]);
        $invoice->update(['total' => 120]);
        immutable();

        $history = ApexHistory::query()->where('action_type', 'update')->sole();
        $result = app(RollbackService::class)->rollback($history->id);

        expect($result['technical_details'])->toBe('This action cannot be rolled back.')
            ->and($history->userCanRollback())->toBeFalse()
            ->and($invoice->fresh()->total)->toBe(120);
    });
});

describe('rollback permission (fails closed)', function () {
    beforeEach(function () {
        $this->invoice = Invoice::query()->create(['number' => 'FN-1', 'total' => 100]);
        $this->invoice->update(['total' => 120]);
        $this->historyId = ApexHistory::query()->where('action_type', 'update')->value('id');
    });

    it('rolls back when the gate allows it', function () {
        signedIn();
        allowRollback();

        expect(app(RollbackService::class)->rollback($this->historyId)['success'])->toBeTrue()
            ->and($this->invoice->fresh()->total)->toBe(100);
    });

    it('refuses when the gate denies it', function () {
        signedIn();
        allowRollback(false);

        expect(app(RollbackService::class)->rollback($this->historyId)['technical_details'])->toBe(DENIED)
            ->and($this->invoice->fresh()->total)->toBe(120);
    });

    it('refuses while the configured gate is not defined', function () {
        signedIn();

        expect(app(RollbackService::class)->rollback($this->historyId)['technical_details'])->toBe(DENIED)
            ->and(ApexHistory::query()->find($this->historyId)->userCanRollback())->toBeFalse();
    });

    it('refuses a guest', function () {
        allowRollback();

        expect(app(RollbackService::class)->rollback($this->historyId)['technical_details'])->toBe(DENIED);
    });

    it('uses roles when no gate is set, and refuses a user model without hasAnyRole()', function () {
        config()->set('apex.audit.history.rollback_permissions', ['roles' => ['admin']]);
        signedIn();

        expect(app(RollbackService::class)->rollback($this->historyId)['technical_details'])->toBe(DENIED);
    });

    it('rolls back a delete by restoring the soft-deleted row', function () {
        signedIn();
        allowRollback();
        $this->invoice->delete();
        $deleted = ApexHistory::query()->where('action_type', 'delete')->value('id');

        $result = app(RollbackService::class)->rollback($deleted);

        expect($result['success'])->toBeTrue()
            ->and(Invoice::query()->find($this->invoice->id))->not->toBeNull()
            ->and(Invoice::withTrashed()->count())->toBe(1); // restored, not re-created
    });

    it('applies a rollback once: a second call is refused', function () {
        signedIn();
        allowRollback();

        app(RollbackService::class)->rollback($this->historyId);

        expect(app(RollbackService::class)->rollback($this->historyId)['technical_details'])->toBe('This action has already been rolled back.')
            ->and(ApexAudit::query()->where('event_type', 'rollback_action')->count())->toBe(1);
    });
});

describe('UI actions', function () {
    function uiActions(): array
    {
        return ApexAudit::query()->where('event_type', 'ui_action')->pluck('action_type')->all();
    }

    it('records any UI action while no list is set', function () {
        app(AuditService::class)->logUIAction(['action_type' => 'button_click']);

        expect(uiActions())->toBe(['button_click']);
    });

    it('records only the named actions when a list is set', function () {
        config()->set('apex.audit.audit.ui_actions', ['fee_note_sent']);

        app(AuditService::class)->logUIAction(['action_type' => 'button_click']);
        app(AuditService::class)->logUIAction(['action_type' => 'fee_note_sent']);

        expect(uiActions())->toBe(['fee_note_sent']);
    });

    it('records through the apex_audit_ui_action() helper', function () {
        config()->set('apex.audit.audit.ui_actions', ['export']);

        apex_audit_ui_action('export', 'export-button');

        expect(ApexAudit::query()->where('event_type', 'ui_action')->first()?->only(['action_type', 'source_element']))
            ->toBe(['action_type' => 'export', 'source_element' => 'export-button']);
    });

    it('records none with an empty list', function () {
        config()->set('apex.audit.audit.ui_actions', []);

        app(AuditService::class)->logUIAction(['action_type' => 'fee_note_sent']);

        expect(uiActions())->toBe([]);
    });
});

describe('a failed audit write', function () {
    beforeEach(fn () => Schema::drop('apex_history'));

    it('is only logged by default', function () {
        expect(Invoice::query()->create(['number' => 'FN-1', 'total' => 100])->exists)->toBeTrue();
    });

    it('is rethrown with throw_on_failure, so the change fails with it', function () {
        config()->set('apex.audit.audit.throw_on_failure', true);

        expect(fn () => DB::transaction(fn () => Invoice::query()->create(['number' => 'FN-1', 'total' => 100])))
            ->toThrow(Exception::class);
        expect(Invoice::query()->count())->toBe(0);
    });
});

describe('history service', function () {
    it('lists a model\'s history, newest first, and filters by rollback status', function () {
        $invoice = Invoice::query()->create(['number' => 'FN-1', 'total' => 100]);
        $invoice->update(['total' => 120]);
        $service = app(HistoryService::class);

        expect($service->getModelHistory($invoice)->pluck('action_type')->all())->toBe(['update', 'create'])
            ->and($service->getModelHistory($invoice, 20, ['rollback_status' => 'can_rollback'])->pluck('action_type')->all())->toBe(['update'])
            ->and($service->getRecentActivity(7)->total())->toBe(2)
            ->and($service->getModelTypeHistory(Invoice::class)->total())->toBe(2);
    });
});

describe('where rows go', function () {
    it('writes on the default connection with the default config and no tenancy package', function () {
        config()->set('apex.audit.tenancy.enabled', 'auto');
        Invoice::query()->create(['number' => 'FN-1', 'total' => 100]);

        expect(ApexAudit::query()->count())->toBe(1);
    });

    it('writes nothing outside a tenant when the fallback is skip', function () {
        config()->set('apex.audit.tenancy.enabled', true);
        config()->set('apex.audit.tenancy.fallback_behavior', 'skip');
        Invoice::query()->create(['number' => 'FN-1', 'total' => 100]);
        app(AuditService::class)->logCustomAction(['action_type' => 'export']);

        config()->set('apex.audit.tenancy.enabled', false);
        expect(ApexAudit::query()->count())->toBe(0);
    });
});

describe('the middleware and helpers', function () {
    it('records a UI action from the apex.audit.config middleware', function () {
        // The action name defaults to the route name
        Route::middleware('apex.audit.config:log_ui_action:true')->get('/export', fn () => 'ok')->name('export');
        config()->set('apex.audit.audit.ui_actions', ['export']);

        $this->get('/export')->assertOk();

        expect(ApexAudit::query()->where('event_type', 'ui_action')->value('action_type'))->toBe('export');
    });

    it('rethrows from the helpers with throw_on_failure', function () {
        Schema::drop('apex_history');
        Schema::drop('apex_audit');
        config()->set('apex.audit.audit.throw_on_failure', true);

        expect(fn () => apex_audit_log('export'))->toThrow(Exception::class)
            ->and(fn () => apex_audit_ui_action('export'))->toThrow(Exception::class);
    });
});
