<?php

namespace App\Rest\Input;

use App\Domain\Report;
use App\Domain\ReportFormat;
use OpenApi\Attributes as OA;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class ExportInput
{
    public function __construct(
        #[Assert\Choice(callback: [Report::class, 'values'])]
        #[OA\Property(enum: Report::class)]
        public string $report,
        #[Assert\Choice(callback: [ReportFormat::class, 'values'])]
        #[OA\Property(enum: ReportFormat::class)]
        public string $format,
    ) {
    }
}
