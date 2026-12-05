<?php

declare(strict_types=1);

use App\Domain\Audit\Http\Controllers\AuditController;
use App\Domain\Dashboard\Http\Controllers\DashboardController;
use App\Domain\Email\Http\Controllers\EmailDomainController;
use App\Domain\Email\Http\Controllers\EmailIdentityController;
use App\Domain\Email\Http\Controllers\EmailProviderController;
use App\Domain\Identity\Http\Controllers\InvitationController;
use App\Domain\Identity\Http\Controllers\PreferenceController;
use App\Domain\Identity\Http\Controllers\RoleController;
use App\Domain\Identity\Http\Controllers\SearchController;
use App\Domain\Identity\Http\Controllers\UserController;
use App\Domain\Integrations\Http\Controllers\IntegrationController;
use App\Domain\Live\Http\LiveController;
use App\Domain\Messaging\Http\Controllers\DeliveryCheckController;
use App\Domain\Messaging\Http\Controllers\InboxController;
use App\Domain\Messaging\Http\Controllers\OutboxController;
use App\Domain\Messaging\Http\Controllers\ProviderController;
use App\Domain\Messaging\Http\Controllers\RecurringController;
use App\Domain\Messaging\Http\Controllers\ReminderRuleController;
use App\Domain\Messaging\Http\Controllers\SendController;
use App\Domain\Messaging\Http\Controllers\TemplateController;
use App\Domain\Notifications\Http\Controllers\NotificationController;
use App\Domain\Orders\Http\Controllers\OrderController;
use App\Domain\Records\Http\Controllers\GroupController;
use App\Domain\Records\Http\Controllers\PersonController;
use App\Domain\Records\Http\Controllers\PersonLookupController;
use App\Domain\Records\Http\Controllers\PersonTransferController;
use App\Domain\Scheduling\Http\Controllers\AppointmentController;
use App\Domain\Scheduling\Http\Controllers\AppointmentTypeController;
use App\Domain\Settings\Http\Controllers\WorkspaceSettingsController;
use App\Domain\Tenancy\Http\Controllers\BranchController;
use App\Domain\Tenancy\Http\Controllers\TenantDomainController;
use Illuminate\Support\Facades\Route;

/*
| Tenant application routes. Registered under /t/{tenant} with web, auth, tenant and
| tenant.member middleware (bootstrap/app.php). Subdomains and custom domains reach the same
| routes through IdentifyTenantFromHost.
*/

Route::get('dashboard', DashboardController::class)->name('dashboard');

Route::get('roles', [RoleController::class, 'index'])->name('roles.index');
Route::get('roles/create', [RoleController::class, 'create'])->name('roles.create');
Route::post('roles', [RoleController::class, 'store'])->name('roles.store');
Route::put('roles/matrix', [RoleController::class, 'matrix'])->name('roles.matrix');
Route::get('roles/{role}/edit', [RoleController::class, 'edit'])->name('roles.edit');
Route::put('roles/{role}', [RoleController::class, 'update'])->name('roles.update');
Route::post('roles/{role}/duplicate', [RoleController::class, 'duplicate'])->name('roles.duplicate');
Route::delete('roles/{role}', [RoleController::class, 'destroy'])->name('roles.destroy');

Route::get('users', [UserController::class, 'index'])->name('users.index');
Route::put('users/{membership}', [UserController::class, 'update'])->name('users.update');
Route::post('users/{membership}/disable', [UserController::class, 'disable'])->name('users.disable');
Route::post('users/{membership}/enable', [UserController::class, 'enable'])->name('users.enable');
Route::post('invitations', [InvitationController::class, 'store'])->name('invitations.store');
Route::post('invitations/{invitation}/resend', [InvitationController::class, 'resend'])->name('invitations.resend');
Route::delete('invitations/{invitation}', [InvitationController::class, 'destroy'])->name('invitations.destroy');

Route::get('people', [PersonController::class, 'index'])->name('people.index');
Route::post('people', [PersonController::class, 'store'])->name('people.store');
Route::get('people/lookup', PersonLookupController::class)->name('people.lookup');
Route::get('people/export', [PersonTransferController::class, 'export'])->name('people.export');
Route::post('people/import', [PersonTransferController::class, 'import'])->name('people.import');
Route::get('people/{person}', [PersonController::class, 'show'])->name('people.show');
Route::put('people/{person}', [PersonController::class, 'update'])->name('people.update');
Route::delete('people/{person}', [PersonController::class, 'destroy'])->name('people.destroy');
Route::post('people/{person}/consent', [PersonController::class, 'consent'])->name('people.consent');

Route::get('groups', [GroupController::class, 'index'])->name('groups.index');
Route::post('groups', [GroupController::class, 'store'])->name('groups.store');
Route::get('groups/{group}', [GroupController::class, 'show'])->name('groups.show');
Route::put('groups/{group}', [GroupController::class, 'update'])->name('groups.update');
Route::delete('groups/{group}', [GroupController::class, 'destroy'])->name('groups.destroy');
Route::post('groups/{group}/members', [GroupController::class, 'addMembers'])->name('groups.members.add');
Route::delete('groups/{group}/members', [GroupController::class, 'removeMembers'])->name('groups.members.remove');

Route::get('calendar', [AppointmentController::class, 'calendar'])->name('appointments.calendar');
Route::get('today', [AppointmentController::class, 'today'])->name('appointments.today');
Route::post('appointments', [AppointmentController::class, 'store'])->name('appointments.store');
Route::put('appointments/{appointment}', [AppointmentController::class, 'update'])->name('appointments.update');
Route::put('appointments/{appointment}/status', [AppointmentController::class, 'status'])->name('appointments.status');
Route::get('sms/providers', [ProviderController::class, 'index'])->name('providers.index');
Route::post('sms/providers', [ProviderController::class, 'store'])->name('providers.store');
Route::put('sms/providers/{provider}', [ProviderController::class, 'update'])->name('providers.update');
Route::post('sms/providers/{provider}/test', [ProviderController::class, 'test'])->name('providers.test');
Route::put('sms/providers/{provider}/delivery-reports', [ProviderController::class, 'deliveryReports'])->name('providers.delivery-reports');
Route::post('sms/providers/{provider}/send-test', [ProviderController::class, 'sendTest'])->name('providers.send-test');

Route::get('email', [EmailProviderController::class, 'index'])->name('email.index');
Route::post('email/providers', [EmailProviderController::class, 'store'])->name('email.providers.store');
Route::put('email/providers/{provider}', [EmailProviderController::class, 'update'])->name('email.providers.update');
Route::delete('email/providers/{provider}', [EmailProviderController::class, 'destroy'])->name('email.providers.destroy');
Route::post('email/providers/{provider}/test', [EmailProviderController::class, 'test'])->middleware('throttle:20,1')->name('email.providers.test');
Route::post('email/providers/{provider}/send-test', [EmailProviderController::class, 'sendTest'])->middleware('throttle:10,1')->name('email.providers.send-test');
Route::post('email/domains', [EmailDomainController::class, 'store'])->name('email.domains.store');
Route::post('email/domains/{domain}/check', [EmailDomainController::class, 'check'])->middleware('throttle:20,1')->name('email.domains.check');
Route::delete('email/domains/{domain}', [EmailDomainController::class, 'destroy'])->name('email.domains.destroy');
Route::post('email/identities', [EmailIdentityController::class, 'store'])->name('email.identities.store');
Route::put('email/identities/{identity}', [EmailIdentityController::class, 'update'])->name('email.identities.update');
Route::delete('email/identities/{identity}', [EmailIdentityController::class, 'destroy'])->name('email.identities.destroy');

Route::get('integrations', [IntegrationController::class, 'index'])->name('integrations.index');
Route::post('integrations', [IntegrationController::class, 'store'])->name('integrations.store');
Route::get('integrations/{connection}', [IntegrationController::class, 'show'])->name('integrations.show');
Route::put('integrations/{connection}', [IntegrationController::class, 'update'])->name('integrations.update');
Route::delete('integrations/{connection}', [IntegrationController::class, 'destroy'])->name('integrations.destroy');
Route::post('integrations/{connection}/sign-in', [IntegrationController::class, 'signIn'])->name('integrations.sign-in');
Route::post('integrations/{connection}/test', [IntegrationController::class, 'test'])->middleware('throttle:20,1')->name('integrations.test');
Route::post('integrations/{connection}/actions/{action}', [IntegrationController::class, 'execute'])->middleware('throttle:30,1')->name('integrations.execute');
Route::post('integrations/{connection}/sync/{job}', [IntegrationController::class, 'sync'])->middleware('throttle:10,1')->name('integrations.sync');

Route::get('inbox', [InboxController::class, 'index'])->name('inbox.index');
Route::post('inbox/{conversation}/reply', [InboxController::class, 'reply'])->name('inbox.reply');
Route::patch('inbox/{conversation}', [InboxController::class, 'update'])->name('inbox.update');
Route::get('sms/send', [SendController::class, 'create'])->name('send.create');
Route::post('sms/send/review', [SendController::class, 'review'])->name('send.review');
Route::post('sms/send', [SendController::class, 'store'])->name('send.store');
Route::get('sms/outbox', [OutboxController::class, 'index'])->name('outbox.index');
Route::delete('sms/outbox/failed', [OutboxController::class, 'deleteFailed'])->middleware('throttle:10,1')->name('outbox.delete-failed');
Route::get('sms/not-received', [DeliveryCheckController::class, 'index'])->name('not-received.index');
Route::post('sms/not-received/resend', [DeliveryCheckController::class, 'resend'])->middleware('throttle:10,1')->name('not-received.resend');
Route::get('sms/not-received/export', [DeliveryCheckController::class, 'export'])->name('not-received.export');
Route::post('sms/outbox/retry-failed', [OutboxController::class, 'retryFailed'])->middleware('throttle:10,1')->name('outbox.retry-failed');
Route::get('sms/outbox/{message}/events', [OutboxController::class, 'events'])->name('outbox.events');
Route::post('sms/outbox/{message}/retry', [OutboxController::class, 'retry'])->name('outbox.retry');
Route::post('sms/outbox/{message}/cancel', [OutboxController::class, 'cancel'])->name('outbox.cancel');
Route::get('reminders', [ReminderRuleController::class, 'index'])->name('reminders.index');
Route::post('reminders', [ReminderRuleController::class, 'store'])->name('reminders.store');
Route::put('reminders/{rule}', [ReminderRuleController::class, 'update'])->name('reminders.update');
Route::delete('reminders/{rule}', [ReminderRuleController::class, 'destroy'])->name('reminders.destroy');
Route::get('recurring', [RecurringController::class, 'index'])->name('recurring.index');
Route::post('recurring', [RecurringController::class, 'store'])->name('recurring.store');
Route::post('recurring/preview', [RecurringController::class, 'preview'])->name('recurring.preview');
Route::put('recurring/{schedule}', [RecurringController::class, 'update'])->name('recurring.update');
Route::delete('recurring/{schedule}', [RecurringController::class, 'destroy'])->name('recurring.destroy');
Route::get('sms/templates', [TemplateController::class, 'index'])->name('templates.index');
Route::post('sms/templates', [TemplateController::class, 'store'])->name('templates.store');
Route::post('sms/templates/preview', [TemplateController::class, 'preview'])->name('templates.preview');
Route::put('sms/templates/{template}', [TemplateController::class, 'update'])->name('templates.update');
Route::delete('sms/templates/{template}', [TemplateController::class, 'destroy'])->name('templates.destroy');

Route::get('orders', [OrderController::class, 'index'])->name('orders.index');
Route::post('orders', [OrderController::class, 'store'])->name('orders.store');
Route::put('orders/{order}', [OrderController::class, 'update'])->name('orders.update');
Route::put('orders/{order}/stage', [OrderController::class, 'stage'])->name('orders.stage');
Route::get('appointment-types', [AppointmentTypeController::class, 'index'])->name('appointment-types.index');
Route::post('appointment-types', [AppointmentTypeController::class, 'store'])->name('appointment-types.store');
Route::put('appointment-types/{type}', [AppointmentTypeController::class, 'update'])->name('appointment-types.update');

Route::get('settings', [WorkspaceSettingsController::class, 'index'])->name('workspace-settings.index');
Route::put('settings', [WorkspaceSettingsController::class, 'update'])->name('workspace-settings.update');

Route::get('domains', [TenantDomainController::class, 'index'])->name('domains.index');
Route::post('domains', [TenantDomainController::class, 'store'])->name('domains.store');
Route::post('domains/{domain}/verify', [TenantDomainController::class, 'verify'])->middleware('throttle:20,1')->name('domains.verify');
Route::put('domains/{domain}/primary', [TenantDomainController::class, 'primary'])->name('domains.primary');
Route::delete('domains/{domain}', [TenantDomainController::class, 'destroy'])->name('domains.destroy');

Route::get('branches', [BranchController::class, 'index'])->name('branches.index');
Route::post('branches', [BranchController::class, 'store'])->name('branches.store');
Route::put('branches/{branch}', [BranchController::class, 'update'])->name('branches.update');
Route::delete('branches/{branch}', [BranchController::class, 'destroy'])->name('branches.destroy');

Route::get('audit', [AuditController::class, 'index'])->name('audit.index');

Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
Route::get('live', LiveController::class)->middleware('throttle:240,1')->name('live');
Route::post('notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
Route::post('notifications/{notification}/read', [NotificationController::class, 'read'])->name('notifications.read');
Route::put('preferences/branch', [PreferenceController::class, 'branch'])->name('preferences.branch');
Route::get('search', SearchController::class)->middleware('throttle:60,1')->name('search');
