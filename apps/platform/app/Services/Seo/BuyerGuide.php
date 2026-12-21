<?php

declare(strict_types=1);

namespace App\Services\Seo;

final class BuyerGuide
{
    private const GUIDES = [
        'kmj-cloudos' => [
            'question' => 'How do I check cloud access and licence costs for one organisation?',
            'answer' => 'Compare the monthly price for one organisation with the annual total. Add GST and any external provider charges, then confirm who can request access and when the licence renews.',
            'steps' => ['Plan unit', 'Annual cost', 'Renewal'],
        ],
        'kmj-calibration-pro' => [
            'question' => 'Can I preview projector calibration without connecting a camera?',
            'answer' => 'Yes. Use the sample capture to inspect grid alignment and overlap without a camera. A clean simulation still needs a separate check with the venue’s lenses, projectors and screen.',
            'steps' => ['Sample capture', 'Grid alignment', 'Site check'],
        ],
        'kmj-omnidesk' => [
            'question' => 'When would a support session need a relay instead of a direct connection?',
            'answer' => 'A relay can carry traffic when network rules prevent a direct connection. For a Windows pilot, request two consenting test PCs and compare reconnect behaviour on both paths under limited bandwidth.',
            'steps' => ['Consent', 'Direct path', 'Relay test'],
        ],
        'kmj-cinema-platform' => [
            'question' => 'How can a cinema synchronise seats and effects with a film?',
            'answer' => 'Map each effect to a film timecode and review the cue list against the soundtrack in simulation. A motion installation also needs a qualified on-site assessment of controllers and safety systems.',
            'steps' => ['Film timecode', 'Cue review', 'Site assessment'],
        ],
        'kmj-360-dome' => [
            'question' => 'How does dome projection differ from a motion cinema setup?',
            'answer' => 'Dome projection maps imagery onto a curved surface. Motion cinema coordinates physical effects with playback. For a planetarium brief, include dome diameter, seating angle and projector positions.',
            'steps' => ['Screen shape', 'Sightlines', 'Coverage'],
        ],
        'kmj-cinema-player' => [
            'question' => 'Do I need a cinema controller or just a playback tool?',
            'answer' => 'For a fixed screen with picture and sound alone, evaluate playback first. List the file format, frame rate and audio outputs. Timed seats or environmental effects require a separate control assessment.',
            'steps' => ['Media format', 'Audio outputs', 'Effect cues'],
        ],
        'kmj-immersive-cinema-suite' => [
            'question' => 'Which immersive formats should a new attraction evaluate?',
            'answer' => 'Start with the experience visitors should feel. Compare seat movement, sensory effects and reset time between shows. Ask for an equipment list for each proposed format because a dimension label alone cannot specify the installation.',
            'steps' => ['Guest experience', 'Equipment list', 'Reset time'],
        ],
        'kmj-licensing-hub' => [
            'question' => 'How can I test licence revocation before onboarding customers?',
            'answer' => 'Use a disposable test licence in an isolated environment. Record a successful check, revoke the licence and repeat the check. Verify rejection and document how long an offline client retains access.',
            'steps' => ['Issue test licence', 'Revoke', 'Recheck access'],
        ],
        'kmj-codebridge' => [
            'question' => 'How do I give an AI assistant access to only one project?',
            'answer' => 'Authorise one sample repository for read access. Ask the assistant to inspect a test there and confirm that a second sample project stays inaccessible. Review write permissions separately before requesting changes.',
            'steps' => ['Project scope', 'Read test', 'Boundary check'],
        ],
        'kmj-forge' => [
            'question' => 'How do I connect an AI code change to its requirement and tests?',
            'answer' => 'Give the requirement a concrete example, such as rejecting an empty invoice number. Link the failing test to the proposed diff and attach the passing rerun so a reviewer can reproduce the result.',
            'steps' => ['Requirement', 'Diff', 'Test evidence'],
        ],
        'kmj-agent' => [
            'question' => 'How can I verify a proposed fix for a failing test?',
            'answer' => 'Run the smallest failing case before the change. Review the proposed fix, rerun that same case and test a neighbouring input. A passing result means little if the original assertion was removed.',
            'steps' => ['Reproduce', 'Inspect fix', 'Retest'],
        ],
        'kmj-connect' => [
            'question' => 'How does account-based access differ from remote support?',
            'answer' => 'Account-based access ties a person to an approved computer over time. Assisted support focuses on a specific session. Decide who approves devices, how consent is recorded and when access ends.',
            'steps' => ['Identity', 'Device approval', 'Revocation'],
        ],
        'kmj-cloud-nexus' => [
            'question' => 'What is the purpose of the KMJ engineering IDE?',
            'answer' => 'The research explores a Code OSS workspace for engineers maintaining KMJ services. Evaluate it with a sample project by tracing one configuration change from editor to local test and review.',
            'steps' => ['Workspace', 'Local test', 'Review'],
        ],
        'kmj-autonomous-cloud-ide' => [
            'question' => 'Where could a distributed team review an AI code change?',
            'answer' => 'A shared workspace could bring the proposed diff, its test output and reviewer feedback together. For a pilot, check whether a second engineer can reproduce the result without access to production secrets.',
            'steps' => ['Isolated workspace', 'Test output', 'Peer review'],
        ],
        'kmj-creative-studio' => [
            'question' => 'How can a production team map narration to a scene?',
            'answer' => 'Break the script into spoken lines. Pair each line with a shot, a duration and a sound cue. For example, a four-second opening line could accompany a wide venue shot before a cut to the stage.',
            'steps' => ['Narration', 'Shot timing', 'Sound cue'],
        ],
    ];

    /**
     * @param  array<string, mixed>  $product
     * @return array{question:string,answer:string,steps:list<string>}|null
     */
    public static function forProduct(array $product): ?array
    {
        $guide = self::GUIDES[$product['slug'] ?? ''] ?? null;
        if ($guide === null) {
            return null;
        }

        foreach (array_slice((array) ($product['content']['faqs'] ?? []), 0, 8) as $faq) {
            if (is_string($faq['question'] ?? null) && is_string($faq['answer'] ?? null)
                && strcasecmp(trim($faq['question']), $guide['question']) === 0
                && trim($faq['answer']) !== '') {
                return null;
            }
        }

        return $guide;
    }
}
