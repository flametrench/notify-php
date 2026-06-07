# Changelog

All notable changes to `flametrench/notify` are recorded here.
Spec-level changes live in [`spec/CHANGELOG.md`](https://github.com/flametrench/spec/blob/main/CHANGELOG.md).

## [v0.4.0] — 2026-06-07

### Added
- Initial release — `flametrench/notify` v0.4.0 (ADR 0022 / spec v0.4).
- `Notification` value object: `id` (`not_<32hex>`), `scope`, `recipientUsrId`, `type`, `subject`, `data`, `state`, `createdAt`, `stateChangedAt`.
- `NotificationState` enum: `unread | read | dismissed`.
- `Subject` value object: `kind` + `id`.
- `NotificationPage` value object: `data` + `nextCursor`.
- `NotifyStore` interface: `createNotification`, `getNotification`, `listNotifications`, `countUnread`, `markRead`, `markUnread`, `dismiss`.
- `InMemoryNotifyStore`: spec-conformant reference implementation with optional audit emitter hook.
- State machine: `unread ⇄ read`, `unread|read → dismissed` (terminal). Dismissed notifications raise `PreconditionException` on further transitions.
- Recipient-scope / existence non-disclosure: cross-recipient and non-existent targets both raise `NotFoundException` with no differential.
- Input validation per ADR 0022 + PR #54 error taxonomy: `InvalidFormatException` (field: `recipient_usr_id`, `scope`, `type`, `subject`, `data`), `PreconditionException` (terminal-state transition).
- Audit emission hook (optional callable) for `createNotification` (`notify.create`) and `dismiss` (`notify.dismiss`).
- Requires `flametrench/ids ^0.4.0`.
