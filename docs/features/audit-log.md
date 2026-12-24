# Audit log

- [Introduction](#introduction)
- [Configuration](#configuration)
- [Usage](#usage)
    - [Reading entries](#reading-entries)
    - [Sending entries elsewhere](#sending-entries-elsewhere)

## Introduction

The package writes security events to the append-only `audit_logs` table, from its own [events](../events.md) and Laravel's and Fortify's. Each entry holds the actor, the account it is about, the channel, the factors proved in the request, the IP address, the user agent and an id shared by the request's entries. Entries never hold credentials or email addresses.

## Configuration

`audit.enabled` turns the log off. `audit.model` swaps the model and `audit.actions.record_audit_log` the action that records an entry. `expiration.audit_log.prune_after_days` sets when the scheduled `model:prune` deletes old entries; `null` keeps them.

## Usage

### Reading entries

```php
use Igne\Auth\Audit\Models\AuditLog;

AuditLog::query()
    ->whereMorphedTo('subject', $user)
    ->latest()
    ->get();
```

A failed login or a lockout keeps the submitted username only as a keyed hash. Find the entries for an address with it:

```php
AuditLog::query()
    ->where('metadata->username_hash', AuditLog::usernameHash('jane@example.com'))
    ->get();
```

Entries can't be changed or deleted through the model. Bulk query updates and deletes bypass that guard: don't use them.

### Sending entries elsewhere

Extend the action to send every entry to a SIEM too:

```php
use Igne\Auth\Audit\Actions\RecordAuditLogAction;
use Igne\Auth\Audit\AuditEntry;

final class RecordAndForwardAuditLog extends RecordAuditLogAction
{
    public function execute(AuditEntry $entry): void
    {
        parent::execute($entry);

        dispatch(new ForwardToSiem($entry));
    }
}
```

```php
'audit' => [
    'actions' => ['record_audit_log' => App\Actions\RecordAndForwardAuditLog::class],
],
```
