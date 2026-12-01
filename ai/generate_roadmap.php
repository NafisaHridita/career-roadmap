<?php
require_once __DIR__ . '/ai_config.php';

function careerAiGenerateRoadmap(string $careerName, array $skills, array $focusSkills = []): array
{
    $skillText = $skills ? implode(', ', $skills) : 'core skills for this career';
    // [ashasuborna] Focus the roadmap on the missing skills (#27)
    $focusText = $focusSkills ? ' The student already has the other skills, so focus the plan on these missing skills: ' . implode(', ', $focusSkills) . '.' : '';
    $prompt = "Create a practical beginner learning roadmap for the career: {$careerName}. Required skills include: {$skillText}.{$focusText} Give a 4-stage plan with goals, topics, hands-on projects, and suggested completion checkpoints. Keep it realistic and clear; do not promise guaranteed employment.";
    return careerAiGenerateText($prompt, ['temperature'=>0.35, 'num_predict'=>800], 180);
}

function careerAiGenerateStructuredRoadmap(string $careerName, array $skills): array
{
    $skillText = $skills ? implode(', ', $skills) : 'core beginner skills for this career';
    $schema = [
        'type' => 'object',
        'properties' => [
            'goal' => ['type' => 'string'],
            'stages' => [
                'type' => 'array', 'minItems' => 4, 'maxItems' => 4,
                'items' => [
                    'type' => 'object',
                    'properties' => [
                        'timeframe' => ['type' => 'string'],
                        'title' => ['type' => 'string'],
                        'focus' => ['type' => 'string'],
                        'actions' => ['type' => 'array', 'minItems' => 2, 'maxItems' => 3, 'items' => ['type' => 'string']],
                        'milestone' => ['type' => 'string'],
                        'video_search' => ['type' => 'string'],
                    ],
                    'required' => ['timeframe', 'title', 'focus', 'actions', 'milestone', 'video_search'],
                    'additionalProperties' => false,
                ],
            ],
        ],
        'required' => ['goal', 'stages'],
        'additionalProperties' => false,
    ];
    $prompt = "Create a realistic, beginner-friendly 12-week learning roadmap for the selected career: {$careerName}. Focus the actions on these skills: {$skillText}. Return exactly four stages covering Explore, Learn, Build, and Review. Each stage needs a timeframe, concise title, focus, 2-3 practical actions, an observable milestone, and a short video_search phrase (never a made-up URL). Assume limited time and budget; say study time can be adjusted. Do not promise employment or assume country, grades, or available hours.";
    $result = careerAiGenerateText($prompt, ['temperature' => 0.3, 'num_predict' => 1800], 180, $schema);
    if (!$result['ok']) return ['ok' => false, 'roadmap' => null, 'error' => $result['error']];

    $json = trim($result['text']);
    if (preg_match('/\{.*\}/s', $json, $match)) $json = $match[0];
    $roadmap = json_decode($json, true);
    if (!is_array($roadmap) || trim((string)($roadmap['goal'] ?? '')) === '' || !is_array($roadmap['stages'] ?? null) || count($roadmap['stages']) !== 4) {
        return ['ok' => false, 'roadmap' => null, 'error' => 'The AI returned an incomplete roadmap. Please try again.'];
    }
    foreach ($roadmap['stages'] as $stage) {
        if (!is_array($stage) || trim((string)($stage['title'] ?? '')) === '' || !is_array($stage['actions'] ?? null) || count($stage['actions']) < 2 || trim((string)($stage['milestone'] ?? '')) === '') {
            return ['ok' => false, 'roadmap' => null, 'error' => 'The AI returned an incomplete roadmap. Please try again.'];
        }
    }
    return ['ok' => true, 'roadmap' => $roadmap, 'error' => ''];
}
?>
