<?php

declare(strict_types=1);

namespace Capell\PasswordPolicy\Support\Privacy;

use Capell\Core\Contracts\Privacy\PrivacySubjectEraser;
use Capell\Core\Contracts\Privacy\PrivacySubjectExporter;
use Capell\Core\Data\Privacy\PrivacyErasureReceiptData;
use Capell\Core\Data\Privacy\PrivacyExportSectionData;
use Capell\Core\Data\Privacy\PrivacySubject;
use Capell\Core\Enums\PrivacyErasureMode;
use Capell\PasswordPolicy\Actions\BuildPasswordHistoryPrivacyExportAction;
use Capell\PasswordPolicy\Actions\ErasePasswordHistoryAction;
use Illuminate\Database\Eloquent\Model;
use Override;

/**
 * Discloses and deletes the password history kept for reuse checks through Core's privacy registry.
 */
final class PasswordPolicyPrivacyContributor implements PrivacySubjectEraser, PrivacySubjectExporter
{
    public const string KEY = 'password-policy';

    #[Override]
    public function contributor(): string
    {
        return self::KEY;
    }

    #[Override]
    public function supports(PrivacySubject $subject): bool
    {
        return $subject->model instanceof Model;
    }

    #[Override]
    public function export(PrivacySubject $subject): PrivacyExportSectionData
    {
        return new PrivacyExportSectionData($subject->model instanceof Model ? BuildPasswordHistoryPrivacyExportAction::run($subject->model) : []);
    }

    #[Override]
    public function erase(PrivacySubject $subject, PrivacyErasureMode $mode): PrivacyErasureReceiptData
    {
        // Records are deleted outright whichever mode is asked for: nothing has to be kept.
        $affectedRecords = $subject->model instanceof Model ? ErasePasswordHistoryAction::run($subject->model) : 0;

        return new PrivacyErasureReceiptData(self::KEY, PrivacyErasureMode::Delete, $affectedRecords);
    }

    #[Override]
    public function retainsSuppressionMarker(): bool
    {
        return false;
    }
}
