<?php

// Copyright 2026 NDC Digital, LLC
// SPDX-License-Identifier: Apache-2.0

declare(strict_types=1);

use Flametrench\Notify\Exceptions\InvalidFormatException;
use Flametrench\Notify\Exceptions\NotFoundException;
use Flametrench\Notify\Exceptions\PreconditionException;
use Flametrench\Notify\InMemoryNotifyStore;
use Flametrench\Notify\Notification;
use Flametrench\Notify\NotificationState;
use Flametrench\Notify\Subject;

const RECIPIENT = 'usr_0190f2a81b3c7abc8123000000000001';
const ORG_SCOPE  = 'org_0190f2a81b3c7abc8123000000000004';

describe('InMemoryNotifyStore', function () {
    beforeEach(function () {
        $this->store = new InMemoryNotifyStore();
    });

    // ── createNotification ──────────────────────────────────────────────────

    it('createNotification returns a Notification with not_ prefixed id', function () {
        $n = $this->store->createNotification(
            recipientUsrId: RECIPIENT,
            scope: ORG_SCOPE,
            type: 'comment.mention',
            subject: new Subject('doc', 'doc_abc'),
            data: ['snippet' => 'hello'],
        );
        expect($n)->toBeInstanceOf(Notification::class);
        expect($n->id)->toMatch('/^not_[0-9a-f]{32}$/');
        expect($n->state)->toBe(NotificationState::Unread);
        expect($n->recipientUsrId)->toBe(RECIPIENT);
        expect($n->scope)->toBe(ORG_SCOPE);
        expect($n->type)->toBe('comment.mention');
    });

    it('created_at and state_changed_at are equal on creation', function () {
        $n = $this->store->createNotification(
            recipientUsrId: RECIPIENT,
            scope: ORG_SCOPE,
            type: 'invite.received',
            subject: new Subject('org', ORG_SCOPE),
            data: [],
        );
        expect($n->createdAt->format('U'))->toBe($n->stateChangedAt->format('U'));
    });

    it('toArray produces snake_case keys with correct shape', function () {
        $n = $this->store->createNotification(
            recipientUsrId: RECIPIENT,
            scope: ORG_SCOPE,
            type: 'job.finished',
            subject: new Subject('doc', 'doc_2f9c1a00000000000000000000000001'),
            data: ['result' => 'ok'],
        );
        $arr = $n->toArray();
        expect($arr['id'])->toMatch('/^not_[0-9a-f]{32}$/');
        expect($arr['scope'])->toBe(ORG_SCOPE);
        expect($arr['recipient_usr_id'])->toBe(RECIPIENT);
        expect($arr['type'])->toBe('job.finished');
        expect($arr['subject'])->toBe(['kind' => 'doc', 'id' => 'doc_2f9c1a00000000000000000000000001']);
        expect($arr['data'])->toBe(['result' => 'ok']);
        expect($arr['state'])->toBe('unread');
        expect($arr['created_at'])->toMatch('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.\d{3}Z$/');
        expect($arr['state_changed_at'])->toMatch('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.\d{3}Z$/');
    });

    // ── getNotification ─────────────────────────────────────────────────────

    it('getNotification retrieves the created notification', function () {
        $created = $this->store->createNotification(
            recipientUsrId: RECIPIENT,
            scope: ORG_SCOPE,
            type: 'comment.mention',
            subject: new Subject('doc', 'doc_abc'),
            data: [],
        );
        $fetched = $this->store->getNotification($created->id, RECIPIENT);
        expect($fetched->id)->toBe($created->id);
    });

    it('getNotification throws NotFoundException for unknown id', function () {
        expect(fn() => $this->store->getNotification('not_' . str_repeat('0', 32), RECIPIENT))
            ->toThrow(NotFoundException::class);
    });

    it('getNotification throws NotFoundException (not Forbidden) for cross-recipient probe', function () {
        $other = 'usr_0190f2a81b3c7abc8123000000000099';
        $n = $this->store->createNotification(
            recipientUsrId: RECIPIENT,
            scope: ORG_SCOPE,
            type: 'comment.mention',
            subject: new Subject('doc', 'doc_1'),
            data: [],
        );
        // A caller who is NOT the recipient gets the same error as "not found"
        expect(fn() => $this->store->getNotification($n->id, $other))
            ->toThrow(NotFoundException::class);
    });

    // ── state machine ───────────────────────────────────────────────────────

    it('markRead transitions state to read', function () {
        $n = $this->store->createNotification(RECIPIENT, ORG_SCOPE, 'a.b', new Subject('doc', 'doc_1'), []);
        $updated = $this->store->markRead($n->id, RECIPIENT);
        expect($updated->state)->toBe(NotificationState::Read);
        expect($updated->stateChangedAt >= $n->stateChangedAt)->toBeTrue();
    });

    it('markUnread transitions state back to unread from read', function () {
        $n = $this->store->createNotification(RECIPIENT, ORG_SCOPE, 'a.b', new Subject('doc', 'doc_1'), []);
        $read   = $this->store->markRead($n->id, RECIPIENT);
        $unread = $this->store->markUnread($read->id, RECIPIENT);
        expect($unread->state)->toBe(NotificationState::Unread);
    });

    it('dismiss transitions to dismissed (terminal)', function () {
        $n = $this->store->createNotification(RECIPIENT, ORG_SCOPE, 'a.b', new Subject('doc', 'doc_1'), []);
        $dismissed = $this->store->dismiss($n->id, RECIPIENT);
        expect($dismissed->state)->toBe(NotificationState::Dismissed);
    });

    it('markRead on dismissed raises PreconditionException', function () {
        $n = $this->store->createNotification(RECIPIENT, ORG_SCOPE, 'a.b', new Subject('doc', 'doc_1'), []);
        $this->store->dismiss($n->id, RECIPIENT);
        expect(fn() => $this->store->markRead($n->id, RECIPIENT))
            ->toThrow(PreconditionException::class);
    });

    it('markUnread on dismissed raises PreconditionException', function () {
        $n = $this->store->createNotification(RECIPIENT, ORG_SCOPE, 'a.b', new Subject('doc', 'doc_1'), []);
        $this->store->dismiss($n->id, RECIPIENT);
        expect(fn() => $this->store->markUnread($n->id, RECIPIENT))
            ->toThrow(PreconditionException::class);
    });

    it('dismiss on dismissed raises PreconditionException', function () {
        $n = $this->store->createNotification(RECIPIENT, ORG_SCOPE, 'a.b', new Subject('doc', 'doc_1'), []);
        $this->store->dismiss($n->id, RECIPIENT);
        expect(fn() => $this->store->dismiss($n->id, RECIPIENT))
            ->toThrow(PreconditionException::class);
    });

    // ── listNotifications ───────────────────────────────────────────────────

    it('listNotifications returns only the requesting recipient\'s notifications', function () {
        $other = 'usr_0190f2a81b3c7abc8123000000000099';
        $this->store->createNotification(RECIPIENT, ORG_SCOPE, 'a.b', new Subject('doc', 'doc_1'), []);
        $this->store->createNotification($other, ORG_SCOPE, 'a.b', new Subject('doc', 'doc_2'), []);

        $page = $this->store->listNotifications(RECIPIENT, ORG_SCOPE);
        expect(count($page->data))->toBe(1);
        expect($page->data[0]->recipientUsrId)->toBe(RECIPIENT);
    });

    it('listNotifications filters by state', function () {
        $n1 = $this->store->createNotification(RECIPIENT, ORG_SCOPE, 'a.b', new Subject('doc', 'doc_1'), []);
        $n2 = $this->store->createNotification(RECIPIENT, ORG_SCOPE, 'a.b', new Subject('doc', 'doc_2'), []);
        $this->store->markRead($n1->id, RECIPIENT);

        $unreadPage = $this->store->listNotifications(RECIPIENT, ORG_SCOPE, state: NotificationState::Unread);
        $readPage   = $this->store->listNotifications(RECIPIENT, ORG_SCOPE, state: NotificationState::Read);

        expect(count($unreadPage->data))->toBe(1);
        expect(count($readPage->data))->toBe(1);
    });

    it('listNotifications filters by type', function () {
        $this->store->createNotification(RECIPIENT, ORG_SCOPE, 'comment.mention', new Subject('doc', 'doc_1'), []);
        $this->store->createNotification(RECIPIENT, ORG_SCOPE, 'invite.received', new Subject('org', ORG_SCOPE), []);

        $page = $this->store->listNotifications(RECIPIENT, ORG_SCOPE, type: 'comment.mention');
        expect(count($page->data))->toBe(1);
        expect($page->data[0]->type)->toBe('comment.mention');
    });

    it('listNotifications paginates correctly', function () {
        for ($i = 0; $i < 5; $i++) {
            $this->store->createNotification(RECIPIENT, ORG_SCOPE, 'a.b', new Subject('doc', "doc_{$i}"), []);
        }

        $first  = $this->store->listNotifications(RECIPIENT, ORG_SCOPE, limit: 3);
        expect(count($first->data))->toBe(3);
        expect($first->nextCursor)->not->toBeNull();

        $second = $this->store->listNotifications(RECIPIENT, ORG_SCOPE, cursor: $first->nextCursor, limit: 3);
        expect(count($second->data))->toBe(2);
        expect($second->nextCursor)->toBeNull();
    });

    // ── countUnread ──────────────────────────────────────────────────────────

    it('countUnread returns count of unread notifications in scope', function () {
        $n1 = $this->store->createNotification(RECIPIENT, ORG_SCOPE, 'a.b', new Subject('doc', 'doc_1'), []);
        $this->store->createNotification(RECIPIENT, ORG_SCOPE, 'a.b', new Subject('doc', 'doc_2'), []);
        $this->store->markRead($n1->id, RECIPIENT);

        expect($this->store->countUnread(RECIPIENT, ORG_SCOPE))->toBe(1);
    });

    it('countUnread returns 0 when no unread notifications', function () {
        expect($this->store->countUnread(RECIPIENT, ORG_SCOPE))->toBe(0);
    });

    it('countUnread does not count other recipients', function () {
        $other = 'usr_0190f2a81b3c7abc8123000000000099';
        $this->store->createNotification($other, ORG_SCOPE, 'a.b', new Subject('doc', 'doc_1'), []);
        expect($this->store->countUnread(RECIPIENT, ORG_SCOPE))->toBe(0);
    });

    // ── audit emission ───────────────────────────────────────────────────────

    it('audit emitter is called on createNotification and dismiss', function () {
        $emitted = [];
        $store = new InMemoryNotifyStore(
            auditEmitter: function (string $action, string $id, string $outcome) use (&$emitted) {
                $emitted[] = compact('action', 'id', 'outcome');
            }
        );

        $n = $store->createNotification(RECIPIENT, ORG_SCOPE, 'a.b', new Subject('doc', 'doc_1'), []);
        $store->dismiss($n->id, RECIPIENT);

        expect(count($emitted))->toBe(2);
        expect($emitted[0]['action'])->toBe('notify.create');
        expect($emitted[0]['outcome'])->toBe('success');
        expect($emitted[1]['action'])->toBe('notify.dismiss');
        expect($emitted[1]['id'])->toBe($n->id);
    });

    // ── input validation ─────────────────────────────────────────────────────

    it('createNotification rejects invalid recipient_usr_id', function () {
        $ex = null;
        try {
            $this->store->createNotification('not-a-usr-id', ORG_SCOPE, 'a.b', new Subject('doc', 'doc_1'), []);
        } catch (InvalidFormatException $e) {
            $ex = $e;
        }
        expect($ex)->not->toBeNull();
        expect($ex->field)->toBe('recipient_usr_id');
    });

    it('createNotification rejects invalid scope (non-org)', function () {
        $ex = null;
        try {
            $this->store->createNotification(RECIPIENT, 'usr_0190f2a81b3c7abc8123000000000001', 'a.b', new Subject('doc', 'doc_1'), []);
        } catch (InvalidFormatException $e) {
            $ex = $e;
        }
        expect($ex)->not->toBeNull();
        expect($ex->field)->toBe('scope');
    });

    it('createNotification rejects invalid type', function () {
        $ex = null;
        try {
            $this->store->createNotification(RECIPIENT, ORG_SCOPE, 'INVALID TYPE!', new Subject('doc', 'doc_1'), []);
        } catch (InvalidFormatException $e) {
            $ex = $e;
        }
        expect($ex)->not->toBeNull();
        expect($ex->field)->toBe('type');
    });

    it('createNotification rejects empty subject.kind', function () {
        $ex = null;
        try {
            $this->store->createNotification(RECIPIENT, ORG_SCOPE, 'a.b', new Subject('', 'doc_1'), []);
        } catch (InvalidFormatException $e) {
            $ex = $e;
        }
        expect($ex)->not->toBeNull();
        expect($ex->field)->toBe('subject');
    });

    it('createNotification rejects data exceeding 16 KB', function () {
        $ex = null;
        try {
            $this->store->createNotification(
                RECIPIENT,
                ORG_SCOPE,
                'a.b',
                new Subject('doc', 'doc_1'),
                ['big' => str_repeat('x', 20_000)],
            );
        } catch (InvalidFormatException $e) {
            $ex = $e;
        }
        expect($ex)->not->toBeNull();
        expect($ex->field)->toBe('data');
    });
});
