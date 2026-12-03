<?php

namespace App\Data\Reports;

/**
 * One user's generations on one day of the report.
 */
readonly class UsageReportUser
{
    public const DELETED_USER_NAME = 'Deleted user';

    /**
     * @param  int|null  $userId  Null once the user deleted their account; their charges stay.
     */
    public function __construct(
        public ?int $userId,
        public string $name,
        public ?string $email,
        public UsageAmounts $amounts,
    ) {
        //
    }
}
