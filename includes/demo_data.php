<?php
/**
 * Made-up sample data for the tour (pages/demo.php). Nothing here comes from
 * the database, and none of these people exist.
 */
return (function () {
    $day = fn(int $offset) => (new DateTimeImmutable('today'))->modify(($offset >= 0 ? '+' : '') . $offset . ' days');

    return [
        'learner' => [
            'name' => 'Aoife',
            'coach' => 'Declan',
            'next' => ['tier' => 'Algebra catch-up', 'price' => 30, 'start' => $day(2)->setTime(17, 0), 'minutes' => 60],
            'messages' => [
                ['from' => 'Aoife', 'text' => 'Hi Declan, can we start with quadratic equations? They are the part I keep getting wrong.'],
                ['from' => 'Declan', 'text' => 'Yes. Bring two questions you got stuck on and we will work through them.'],
                ['from' => 'Aoife', 'text' => 'Will do, see you then.'],
            ],
            'finished' => [
                'tier' => 'Algebra catch-up',
                'start' => $day(-5)->setTime(17, 0),
                'rating' => 5,
                'review' => 'Clear explanations, and we went at my pace. Factorising finally makes sense to me.',
                'reply' => 'Thank you. You did the hard work, see you next week.',
            ],
        ],
        'coach' => [
            'name' => 'Declan',
            'today' => [
                ['time' => '15:00', 'learner' => 'Aoife', 'tier' => 'Algebra catch-up'],
                ['time' => '16:30', 'learner' => 'Pawel', 'tier' => 'Exam practice'],
            ],
            'hours' => ['Monday' => '15:00 to 19:00', 'Wednesday' => '15:00 to 19:00', 'Saturday' => '10:00 to 13:00'],
            'tiers' => [
                ['name' => 'Algebra catch-up', 'price' => 30, 'text' => 'One topic at a time, at your pace.'],
                ['name' => 'Exam practice', 'price' => 40, 'text' => 'Past paper questions with feedback.'],
                ['name' => 'Longer study block', 'price' => 55, 'text' => 'Ninety minutes for a bigger topic.'],
            ],
            'bookings' => ['Upcoming' => 4, 'Completed' => 9, 'Cancelled' => 1],
        ],
        'admin' => [
            'users' => [
                ['name' => 'Aoife', 'email' => 'aoife.demo@example.com', 'type' => 'Learner'],
                ['name' => 'Declan', 'email' => 'declan.demo@example.com', 'type' => 'Coach'],
                ['name' => 'Pawel', 'email' => 'pawel.demo@example.com', 'type' => 'Learner'],
                ['name' => 'Ngozi', 'email' => 'ngozi.demo@example.com', 'type' => 'Coach'],
            ],
            'review' => ['from' => 'Pawel', 'coach' => 'Ngozi', 'rating' => 4, 'text' => 'Helpful session. I would have liked a few more practice questions.'],
            'banned_words' => ['spamlink', 'scam', 'freemoney'],
        ],
    ];
})();
