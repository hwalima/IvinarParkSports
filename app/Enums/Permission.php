<?php

namespace App\Enums;

/**
 * Module-level permissions (blueprint 01 §4 and 05–07).
 *
 * Use with $user->can(Permission::X->value) or the `can:` middleware.
 */
enum Permission: string
{
    // System
    case UsersManage = 'users.manage';
    case DevicesManage = 'devices.manage';

    // Events and venue setup, registry, entries, competition (blueprint 05 §1–4)
    case EventsManage = 'events.manage';
    case RegistryManage = 'registry.manage';
    case EntriesManage = 'entries.manage';
    case EntriesManageOwnSchool = 'entries.manage-own-school';
    case CompetitionManage = 'competition.manage';
    case AssignmentsManage = 'assignments.manage';

    // Results (blueprint 05 §5–8). Writes are further limited per event by assignments.
    case ResultsStart = 'results.start';
    case ResultsEnterTrack = 'results.enter-track';
    case ResultsEnterField = 'results.enter-field';
    case ResultsPhotoFinish = 'results.photo-finish';
    case ResultsConfirmTrack = 'results.confirm-track';
    case ResultsConfirmField = 'results.confirm-field';
    case ResultsPublish = 'results.publish';

    // Call room, gates, accreditation (blueprint 06)
    case CallRoomCheckIn = 'callroom.check-in';
    case AccreditationManage = 'accreditation.manage';
    case GatesScan = 'gates.scan';

    // Screens, announcements, media (blueprint 07 §1, 07 §3, 08)
    case DisplaysControl = 'displays.control';
    case AnnouncementsManage = 'announcements.manage';
    case MediaCameras = 'media.cameras';
    case MediaReplays = 'media.replays';
    case MediaProduction = 'media.production';

    // Sponsors (blueprint 07 §4)
    case SponsorsManage = 'sponsors.manage';
    case SponsorReportsView = 'sponsors.reports.view';

    // Integrity and reports (blueprint 05 §11, 07 §6)
    case ProtestsSubmit = 'protests.submit';
    case ProtestsRule = 'protests.rule';
    case AuditView = 'audit.view';
    case ReportsView = 'reports.view';
}
