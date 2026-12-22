<?php
/** Sample accounts have login-style names. Show a first name for those only. */
function display_name(?string $username): string
{
    static $sample = [
        'john_teacher' => 'John', 'sara_coach' => 'Sara', 'mike_science' => 'Mike',
        'emily_art' => 'Emily', 'david_code' => 'David', 'james_business' => 'James',
        'maria_lang' => 'Maria', 'robert_music' => 'Robert', 'lisa_fitness' => 'Lisa',
        'natalie_history' => 'Natalie', 'kevin_test' => 'Kevin', 'alex_learner' => 'Alex',
        'sophia_student' => 'Sophia', 'tom_fitness' => 'Tom', 'emma_artist' => 'Emma',
        'ryan_business' => 'Ryan', 'jasmine_science' => 'Jasmine',
    ];
    return $sample[$username ?? ''] ?? (string) $username;
}

/** A review of a few words ("it was great") says too little to show to other people. */
function is_listed_review(?string $comment): bool
{
    return mb_strlen(trim($comment ?? '')) >= 20;
}
