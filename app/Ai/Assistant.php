<?php

namespace App\Ai;

use App\Enums\Approval;
use App\Models\AiUsage;
use App\Models\Complaint;
use App\Models\JobCard;
use App\Models\Service;
use App\Support\Money;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * What the assistant does for the garage. Everything it writes is a
 * draft or a suggestion: a person reads it and decides what to keep.
 * The customer's name, phone and email from their record are never sent.
 * Free text is sent as typed: the complaint, the diagnosis, inspection
 * notes and the wording of a complaint.
 */
class Assistant
{
    public function __construct(private readonly ?TextModel $model) {}

    public function isOn(): bool
    {
        return $this->model !== null;
    }

    /**
     * Services from the price list that fit what the customer reported,
     * and checks worth doing first.
     *
     * @return array{services: list<array{id: int, reason: string}>, checks: list<string>}
     */
    public function suggestWork(JobCard $jobCard): array
    {
        $services = Service::query()->active()->orderBy('name')->get(['id', 'name', 'category']);
        $vehicle = $jobCard->vehicle;

        $list = $services->map(fn (Service $service) => "{$service->id}: {$service->name}".($service->category ? " [{$service->category}]" : ''))->implode("\n");

        $reply = $this->ask('Suggest work', <<<'TEXT'
            You help the front desk of a car repair garage turn a customer's complaint into work to quote.
            Choose only from the numbered price list you are given. Suggest at most five services, most likely first, and only ones the complaint really points to.
            Also list up to four short checks the technician should do first to confirm the cause.
            Answer with JSON only, in this exact shape and with no other text:
            {"services": [{"id": 12, "reason": "one short sentence"}], "checks": ["one short sentence"]}
            If nothing on the list fits, return an empty services array.
            TEXT, implode("\n\n", [
            "Vehicle: {$vehicle->year} {$vehicle->make} {$vehicle->model}".($jobCard->odometer ? ", odometer {$jobCard->odometer}" : ''),
            "The customer said: {$jobCard->complaint}",
            filled($jobCard->diagnosis) ? "The technician found: {$jobCard->diagnosis}" : '',
            "Price list:\n{$list}",
        ]), 1200);

        $data = $this->json($reply);
        $known = $services->pluck('id')->all();

        return [
            'services' => collect($data['services'] ?? [])
                ->filter(fn ($row) => is_array($row) && in_array((int) ($row['id'] ?? 0), $known, true))
                ->unique('id')
                ->take(5)
                ->map(fn (array $row) => ['id' => (int) $row['id'], 'reason' => Str::limit(trim((string) ($row['reason'] ?? '')), 200)])
                ->values()
                ->all(),
            'checks' => collect($data['checks'] ?? [])
                ->filter(fn ($check) => is_string($check) && trim($check) !== '')
                ->take(4)
                ->map(fn (string $check) => Str::limit(trim($check), 200))
                ->values()
                ->all(),
        ];
    }

    /**
     * The estimate in plain words, for a customer who does not know cars.
     */
    public function explainEstimate(JobCard $jobCard): string
    {
        $vehicle = $jobCard->vehicle;

        $lines = $jobCard->items
            ->where('approval', '!==', Approval::Declined)
            ->map(fn ($item) => "- {$item->description} ({$item->kind->label()}), ".Money::format($item->total))
            ->implode("\n");

        $findings = $jobCard->inspection?->findings()
            ->map(fn ($finding) => "- {$finding->label}: {$finding->rating->label()}".($finding->note ? ", {$finding->note}" : ''))
            ->implode("\n");

        return $this->ask('Explain estimate', <<<'TEXT'
            You write for the customers of a car repair garage. Explain an estimate to someone who does not know cars.
            Write three to six short sentences in plain words: what is wrong, what each main piece of work on the estimate does for them, and what is urgent versus what could wait.
            Only describe work that is on the estimate as work that will be done. If the inspection found something that is not on the estimate, say in one sentence that it was noticed and is not included in this estimate.
            Do not invent faults, prices or promises that are not in what you are given. Do not repeat the prices; the customer sees them beside your text.
            No greeting, no sign-off, no headings, no lists. Plain text only.
            TEXT, implode("\n\n", array_filter([
            "Vehicle: {$vehicle->year} {$vehicle->make} {$vehicle->model}",
            "The customer said: {$jobCard->complaint}",
            filled($jobCard->diagnosis) ? "The technician found: {$jobCard->diagnosis}" : null,
            filled($findings) ? "Inspection points needing attention:\n{$findings}" : null,
            "Work on the estimate:\n{$lines}",
        ])), 800);
    }

    /**
     * A reply to a complaint for staff to edit and send themselves.
     */
    public function draftComplaintReply(Complaint $complaint): string
    {
        $job = $complaint->jobCard;

        return $this->ask('Complaint reply', <<<'TEXT'
            You draft replies for a car repair garage to a customer who has complained. A member of staff will edit and send it.
            Write a short, sincere reply of four to seven sentences: acknowledge what they said in their own terms, apologise once without grovelling, and say the garage would like to look at the vehicle or talk it through, leaving the specifics for staff to fill in.
            Do not admit fault for things you cannot know, do not offer money or free work, and do not invent facts.
            Start with "Hello [name]," exactly on its own line. End with the garage's name alone on the last line. Plain text only.
            TEXT, implode("\n\n", array_filter([
            'Garage: '.config('garage.name'),
            "The customer wrote: {$complaint->details}",
            $job ? "It is about a visit for their {$job->vehicle->make} {$job->vehicle->model}, where they had reported: {$job->complaint}" : null,
        ])), 700);
    }

    private function ask(string $feature, string $instructions, string $question, int $maxTokens): string
    {
        if ($this->model === null) {
            throw new AiException('The assistant is not set up. The owner can connect a provider in Settings.');
        }

        $reply = $this->model->reply($instructions, $question, $maxTokens);

        AiUsage::create([
            'user_id' => Auth::id(),
            'feature' => $feature,
            'provider' => Providers::chosen() ?? 'unknown',
            'model' => $reply->model,
            'input_tokens' => $reply->inputTokens,
            'output_tokens' => $reply->outputTokens,
        ]);

        return $reply->text;
    }

    /**
     * Models often wrap JSON in a code fence or add a sentence around it.
     *
     * @return array<string, mixed>
     */
    private function json(string $text): array
    {
        $start = strpos($text, '{');
        $end = strrpos($text, '}');
        $data = $start !== false && $end !== false ? json_decode(substr($text, $start, $end - $start + 1), true) : null;

        if (! is_array($data)) {
            throw new AiException('The assistant answered in a form that could not be read. Try again.');
        }

        return $data;
    }
}
