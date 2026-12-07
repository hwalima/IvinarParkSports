<?php

namespace App\Enums;

/**
 * Staff roles (blueprint 01 §4).
 *
 * Roles grant module-level permissions. Event-level rights (e.g. "this field
 * judge may write to Girls U17 Triple Jump only") come later from the
 * event_assignments table and are checked on top of these.
 */
enum Role: string
{
    case SuperAdmin = 'super-admin';
    case MeetDirector = 'meet-director';
    case VenueManager = 'venue-manager';
    case TechnicalDelegate = 'technical-delegate';
    case TrackReferee = 'track-referee';
    case FieldReferee = 'field-referee';
    case FieldJudge = 'field-judge';
    case Starter = 'starter';
    case Timekeeper = 'timekeeper';
    case PhotoFinishJudge = 'photo-finish-judge';
    case CallRoomSteward = 'call-room-steward';
    case Announcer = 'announcer';
    case CameraOperator = 'camera-operator';
    case ProductionOperator = 'production-operator';
    case ReplayOperator = 'replay-operator';
    case GateSteward = 'gate-steward';
    case TeamManager = 'team-manager';
    case JuryOfAppeal = 'jury-of-appeal';
    case Sponsor = 'sponsor';

    public function label(): string
    {
        return match ($this) {
            self::SuperAdmin => 'Super Admin',
            self::MeetDirector => 'Meet Director',
            self::VenueManager => 'Venue Manager',
            self::TechnicalDelegate => 'Technical Delegate / Competition Secretary',
            self::TrackReferee => 'Track Referee',
            self::FieldReferee => 'Field Referee',
            self::FieldJudge => 'Field Judge',
            self::Starter => "Starter / Starter's Assistant",
            self::Timekeeper => 'Timekeeper',
            self::PhotoFinishJudge => 'Photo-Finish Judge',
            self::CallRoomSteward => 'Call Room Steward',
            self::Announcer => 'Announcer',
            self::CameraOperator => 'Camera Operator',
            self::ProductionOperator => 'Production Operator',
            self::ReplayOperator => 'Replay Operator',
            self::GateSteward => 'Gate Steward',
            self::TeamManager => 'Team Manager (School)',
            self::JuryOfAppeal => 'Jury of Appeal',
            self::Sponsor => 'Sponsor',
        };
    }

    /**
     * Permissions granted by this role. Super Admin gets everything through
     * a Gate::before() bypass, so it needs none listed here.
     *
     * @return list<Permission>
     */
    public function permissions(): array
    {
        return match ($this) {
            self::SuperAdmin => [],
            self::MeetDirector => [
                Permission::UsersManage,
                Permission::DevicesManage,
                Permission::AssignmentsManage,
                Permission::EventsManage,
                Permission::RegistryManage,
                Permission::EntriesManage,
                Permission::CompetitionManage,
                Permission::ResultsPublish,
                Permission::AnnouncementsManage,
                Permission::DisplaysControl,
                Permission::AccreditationManage,
                Permission::SponsorsManage,
                Permission::ReportsView,
                Permission::AuditView,
            ],
            self::VenueManager => [
                Permission::EventsManage,
                Permission::AccreditationManage,
                Permission::DisplaysControl,
                Permission::SponsorsManage,
                Permission::ReportsView,
            ],
            self::TechnicalDelegate => [
                Permission::EventsManage,
                Permission::RegistryManage,
                Permission::EntriesManage,
                Permission::CompetitionManage,
                Permission::AssignmentsManage,
                Permission::ResultsPublish,
                Permission::ReportsView,
                Permission::AuditView,
            ],
            self::TrackReferee => [
                Permission::ResultsConfirmTrack,
                Permission::AssignmentsManage,
                Permission::ResultsStart,
                Permission::ResultsEnterTrack,
                Permission::ReportsView,
            ],
            self::FieldReferee => [
                Permission::ResultsConfirmField,
                Permission::AssignmentsManage,
                Permission::ResultsEnterField,
                Permission::ReportsView,
            ],
            self::FieldJudge => [Permission::ResultsEnterField],
            self::Starter => [Permission::ResultsStart],
            self::Timekeeper => [Permission::ResultsEnterTrack],
            self::PhotoFinishJudge => [Permission::ResultsPhotoFinish, Permission::MediaReplays],
            self::CallRoomSteward => [Permission::CallRoomCheckIn],
            self::Announcer => [Permission::AnnouncementsManage, Permission::DisplaysControl],
            self::CameraOperator => [Permission::MediaCameras],
            self::ProductionOperator => [Permission::MediaCameras, Permission::MediaProduction, Permission::DisplaysControl],
            self::ReplayOperator => [Permission::MediaReplays, Permission::DisplaysControl],
            self::GateSteward => [Permission::GatesScan],
            self::TeamManager => [Permission::EntriesManageOwnSchool, Permission::ProtestsSubmit],
            self::JuryOfAppeal => [Permission::ProtestsRule, Permission::AuditView],
            self::Sponsor => [Permission::SponsorReportsView],
        };
    }

    /**
     * @return array<string, string> value => label, for select inputs.
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $role) {
            $options[$role->value] = $role->label();
        }

        return $options;
    }
}
