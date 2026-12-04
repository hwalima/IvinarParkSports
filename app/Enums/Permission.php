<?php

namespace App\Enums;

/**
 * Module-level permissions (blueprint §3 and §7).
 *
 * Use with $user->can(Permission::X->value) or the `can:` middleware.
 */
enum Permission: string
{
    // System
    case UsersManage = 'users.manage';
    case DevicesManage = 'devices.manage';

    // Events and venue setup, registry, entries, competition (§7.1–7.4)
    case EventsManage = 'events.manage';
    case RegistryManage = 'registry.manage';
    case EntriesManage = 'entries.manage';
    case EntriesManageOwnSchool = 'entries.manage-own-school';
    case CompetitionManage = 'competition.manage';

    // Results (§7.5–7.7). Writes are further limited per event by assignments.
    case ResultsStart = 'results.start';
    case ResultsEnterTrack = 'results.enter-track';
    case ResultsEnterField = 'results.enter-field';
    case ResultsPhotoFinish = 'results.photo-finish';
    case ResultsConfirmTrack = 'results.confirm-track';
    case ResultsConfirmField = 'results.confirm-field';
    case ResultsPublish = 'results.publish';

    // Call room, gates, accreditation (§7.10)
    case CallRoomCheckIn = 'callroom.check-in';
    case AccreditationManage = 'accreditation.manage';
    case GatesScan = 'gates.scan';

    // Screens, announcements, media (§7.8, §7.11, §7.13)
    case DisplaysControl = 'displays.control';
    case AnnouncementsManage = 'announcements.manage';
    case MediaCameras = 'media.cameras';
    case MediaReplays = 'media.replays';
    case MediaProduction = 'media.production';

    // Sponsors (§7.12)
    case SponsorsManage = 'sponsors.manage';
    case SponsorReportsView = 'sponsors.reports.view';

    // Integrity and reports (§7.14, §7.16)
    case ProtestsSubmit = 'protests.submit';
    case ProtestsRule = 'protests.rule';
    case AuditView = 'audit.view';
    case ReportsView = 'reports.view';
}
