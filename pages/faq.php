<?php
require_once __DIR__ . '/../includes/db_connection.php';

$page_title = 'FAQ: EduCoach';
include __DIR__ . '/../includes/header.php';
?>

<div class="container py-5">
    <div class="row">
        <div class="col-lg-8 mx-auto">
            <h1 class="mb-2">Questions and answers</h1>
            <p class="lead text-muted mb-4">Short answers about what this demo does.</p>
            <h2 class="h4 mt-4 mb-3" id="booking">Booking</h2>
            <div class="accordion">
                <div class="accordion-item">
                    <h3 class="accordion-header">
                        <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#q1" aria-expanded="false" aria-controls="q1">How do I book a session?</button>
                    </h3>
                    <div id="q1" class="accordion-collapse collapse">
                        <div class="accordion-body">Find a coach, open their profile, choose a service tier and pick one of the times offered. The session is booked straight away and appears under My sessions.</div>
                    </div>
                </div>
                <div class="accordion-item">
                    <h3 class="accordion-header">
                        <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#q2" aria-expanded="false" aria-controls="q2">What time zone are the times in?</button>
                    </h3>
                    <div id="q2" class="accordion-collapse collapse">
                        <div class="accordion-body">Irish time (Europe/Dublin). Each session lasts as long as the time shown.</div>
                    </div>
                </div>
                <div class="accordion-item">
                    <h3 class="accordion-header">
                        <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#q3" aria-expanded="false" aria-controls="q3">Can I move or cancel a session?</button>
                    </h3>
                    <div id="q3" class="accordion-collapse collapse">
                        <div class="accordion-body">Yes. Open the session and choose Reschedule or Cancel. A new time has to be approved by the other person.</div>
                    </div>
                </div>
                <div class="accordion-item">
                    <h3 class="accordion-header">
                        <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#q4" aria-expanded="false" aria-controls="q4">Can I add it to my calendar?</button>
                    </h3>
                    <div id="q4" class="accordion-collapse collapse">
                        <div class="accordion-body">Yes. A scheduled session has an Add to calendar button that downloads a calendar file. If the session moves, download it again.</div>
                    </div>
                </div>
                <div class="accordion-item">
                    <h3 class="accordion-header">
                        <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#q5" aria-expanded="false" aria-controls="q5">Do I pay anything?</button>
                    </h3>
                    <div id="q5" class="accordion-collapse collapse">
                        <div class="accordion-body">No. Prices are sample prices and nothing is charged.</div>
                    </div>
                </div>
            </div>
            <h2 class="h4 mt-4 mb-3" id="reviews">Reviews</h2>
            <div class="accordion">
                <div class="accordion-item">
                    <h3 class="accordion-header">
                        <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#q6" aria-expanded="false" aria-controls="q6">Who can leave a review?</button>
                    </h3>
                    <div id="q6" class="accordion-collapse collapse">
                        <div class="accordion-body">The learner of a session, once it has been marked as completed. One review per session.</div>
                    </div>
                </div>
                <div class="accordion-item">
                    <h3 class="accordion-header">
                        <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#q7" aria-expanded="false" aria-controls="q7">Can a coach answer?</button>
                    </h3>
                    <div id="q7" class="accordion-collapse collapse">
                        <div class="accordion-body">The coach of that session can post one reply under the review.</div>
                    </div>
                </div>
            </div>
            <h2 class="h4 mt-4 mb-3" id="coaching">For coaches</h2>
            <div class="accordion">
                <div class="accordion-item">
                    <h3 class="accordion-header">
                        <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#q8" aria-expanded="false" aria-controls="q8">How do I become a coach?</button>
                    </h3>
                    <div id="q8" class="accordion-collapse collapse">
                        <div class="accordion-body">Register as a coach or use <a href="become-coach.php">Become a coach</a>, then add your skills, service tiers and available times.</div>
                    </div>
                </div>
                <div class="accordion-item">
                    <h3 class="accordion-header">
                        <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#q9" aria-expanded="false" aria-controls="q9">How do learners book me?</button>
                    </h3>
                    <div id="q9" class="accordion-collapse collapse">
                        <div class="accordion-body">They pick one of your free times. If you have none listed, hourly times from your weekly hours are offered.</div>
                    </div>
                </div>
                <div class="accordion-item">
                    <h3 class="accordion-header">
                        <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#q10" aria-expanded="false" aria-controls="q10">Do coaches get paid here?</button>
                    </h3>
                    <div id="q10" class="accordion-collapse collapse">
                        <div class="accordion-body">No. This is a demo and no money changes hands.</div>
                    </div>
                </div>
            </div>
            <p class="mt-4"><a href="help.php">Help centre</a></p>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
