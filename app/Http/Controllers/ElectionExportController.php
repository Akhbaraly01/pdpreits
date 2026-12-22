<?php

namespace App\Http\Controllers;

use App\Models\Election;
use App\Modules\Results\Services\ResultAggregator;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Newsroom-ready standings downloads (REQ-MEDIA-01 / Phase 3 export):
 * the same ResultAggregator standings the site displays, exported as
 * CSV/JSON with provenance and citation, so press coverage can cite
 * exactly what APM REITS published.
 */
class ElectionExportController extends Controller
{
    public function __construct(private readonly ResultAggregator $aggregator) {}

    public function csv(Election $election): StreamedResponse
    {
        $standings = $this->aggregator->standings($election);

        return response()->streamDownload(function () use ($standings) {
            $output = fopen('php://output', 'w');
            fputcsv($output, ['position', 'candidate', 'running_mate', 'party', 'party_acronym', 'votes', 'share_percent']);

            foreach ($standings['candidates'] as $row) {
                fputcsv($output, [
                    $row['position'] ?? '',
                    $row['name'],
                    $row['running_mate'] ?? '',
                    $row['party']['name'] ?? '',
                    $row['party']['acronym'] ?? '',
                    $row['votes'] ?? '',
                    $row['share'] ?? '',
                ]);
            }

            fclose($output);
        }, $election->slug.'-standings.csv', ['Content-Type' => 'text/csv']);
    }

    public function json(Election $election): JsonResponse
    {
        $standings = $this->aggregator->standings($election);
        $generatedAt = now();

        return response()->json([
            'election' => [
                'name' => $election->name,
                'slug' => $election->slug,
                'type' => $election->type->value,
                'status' => $election->status->value,
                'election_date' => $election->election_date?->toDateString(),
            ],
            'basis' => $standings['basis'],
            'capital' => [
                'reported_units' => $standings['reported_units'],
                'valid_votes' => $standings['valid_votes'],
            ],
            'leader' => $standings['leader'],
            'margin' => $standings['margin'],
            'candidates' => array_map(fn (array $row) => [
                'position' => $row['position'],
                'name' => $row['name'],
                'running_mate' => $row['running_mate'],
                'party' => $row['party'],
                'votes' => $row['votes'],
                'share' => $row['share'],
            ], $standings['candidates']),
            'generated_at' => $generatedAt->toIso8601String(),
            'citation' => "Source: APM Realtime Election Intelligence Tracking System collation (basis: {$standings['basis']}), generated {$generatedAt->toIso8601String()}. Official declarations remain the sole responsibility of INEC.",
        ]);
    }
}
