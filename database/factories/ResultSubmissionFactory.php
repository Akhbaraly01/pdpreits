<?php

namespace Database\Factories;

use App\Enums\SubmissionStatus;
use App\Models\Election;
use App\Models\PollingUnit;
use App\Models\ResultSubmission;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ResultSubmission>
 */
class ResultSubmissionFactory extends Factory
{
    protected $model = ResultSubmission::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $totalValidVotes = fake()->numberBetween(80, 650);
        $rejectedVotes = fake()->numberBetween(0, 20);
        $spoiledBallotPapers = fake()->numberBetween(0, 15);
        $totalUsedBallotPapers = $totalValidVotes + $rejectedVotes + $spoiledBallotPapers;
        $ballotPapersIssued = $totalUsedBallotPapers + fake()->numberBetween(0, 80);
        $accreditedVoters = $totalValidVotes + $rejectedVotes + fake()->numberBetween(0, 40);
        $registeredVoters = $accreditedVoters + fake()->numberBetween(0, 100);

        return [
            'election_id' => Election::factory(),
            'polling_unit_id' => PollingUnit::factory(),
            'submitted_by' => null,
            'status' => SubmissionStatus::Pending,
            'gps_latitude' => fake()->latitude(4, 14),
            'gps_longitude' => fake()->longitude(2, 15),
            'device_id' => fake()->uuid(),
            'registered_voters' => $registeredVoters,
            'accredited_voters' => $accreditedVoters,
            'ballot_papers_issued' => $ballotPapersIssued,
            'unused_ballot_papers' => $ballotPapersIssued - $totalUsedBallotPapers,
            'spoiled_ballot_papers' => $spoiledBallotPapers,
            'total_used_ballot_papers' => $totalUsedBallotPapers,
            'total_valid_votes' => $totalValidVotes,
            'rejected_votes' => $rejectedVotes,
            'presiding_officer_name' => fake()->name(),
            'result_announced_at' => now(),
            'notes' => null,
            'reported_at' => now(),
            'is_demo' => true,
        ];
    }

    public function verified(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => SubmissionStatus::Verified,
        ]);
    }
}
