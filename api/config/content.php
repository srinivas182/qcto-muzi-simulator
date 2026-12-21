<?php

declare(strict_types=1);

/** Learning content (Sprint 4). Limits keep lessons light on learners' data. */
return [
    'disk' => env('CONTENT_DISK', 'public'),

    // 13 Dec 2026: importing a curriculum launches the programme by itself (ProgrammeLaunch). Off only in tests
    // that check the import on its own.
    'auto_launch' => (bool) env('CONTENT_AUTO_LAUNCH', true),

    // SC-1: simulators can be edited in HQ only when HQ unlocks editing (SimulatorLock); this is the default before
    // HQ chooses. Off on live sites; tests switch it on.
    'simulator_editing' => (bool) env('SIMULATOR_EDITING', false),
    'limits' => [
        // kind => [max KB, allowed MIME types]
        'image' => [400, ['image/jpeg', 'image/png', 'image/webp']],
        'audio' => [1500, ['audio/mpeg', 'audio/mp4', 'audio/aac', 'audio/ogg', 'audio/webm']],
        'video' => [25000, ['video/mp4', 'video/webm']],
        // V-2: classroom video captions (WebVTT), made by the server from HeyGen's subtitles.
        'caption' => [300, ['text/vtt', 'text/plain']],
    ],

    /*
     * Sprint 6.5: batch AI drafting. Which programmes are in each content batch (decision 2), and which scene
     * each duty area's simulator uses: the programme's default, or a scene picked by words in the duty area's
     * title (customer-facing areas get the conversation kit). HQ can change any of them on the board.
     */
    'batches' => [
        1 => ['laptop-pc-repair', 'cellphone-repair', 'business-process-outsourcing', 'end-user-computing-intermediate', 'cybersecurity-defender', 'robotics'],
        2 => ['technical-support', 'systems-support', 'systems-development', 'data-analytics', 'drone-piloting-repairs', 'technopreneur', 'end-user-computing-advanced'],
    ],
    'scenes' => [
        'laptop-pc-repair' => ['default' => 'laptop-bench', 'by_title' => ['customer' => 'shop-counter', 'build' => 'pc-bench']],
        'cellphone-repair' => ['default' => 'phone-bench', 'by_title' => ['customer' => 'shop-counter', 'handover' => 'shop-counter']],
        'business-process-outsourcing' => ['default' => 'agent-desk', 'by_title' => ['voice' => 'phone-call', 'complaint' => 'phone-call']],
        'end-user-computing-intermediate' => ['default' => 'office-desk'],
        'end-user-computing-advanced' => ['default' => 'office-desk'],
        'cybersecurity-defender' => ['default' => 'soc-desk'],
        'robotics' => ['default' => 'robot-cell'],
        'technical-support' => ['default' => 'helpdesk-desk', 'by_title' => ['request' => 'phone-call', 'hardware' => 'pc-bench']],
        'systems-support' => ['default' => 'helpdesk-desk', 'by_title' => ['hardware' => 'pc-bench']],
        'systems-development' => ['default' => 'office-desk'],
        'data-analytics' => ['default' => 'office-desk'],
        'drone-piloting-repairs' => ['default' => 'drone-bench', 'by_title' => ['customer' => 'shop-counter']],
        'technopreneur' => ['default' => 'shop-counter', 'by_title' => ['finance' => 'office-desk', 'record' => 'office-desk']],
    ],
];
