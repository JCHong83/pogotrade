<?php

// How long personal data is kept once it's no longer needed (GDPR Art. 5(1)(e),
// PIPA Art. 21). `php artisan privacy:prune` runs daily (routes/console.php) and
// applies these; the privacy policy states the same periods.

return [

    // Removal requests: the requester's name, email and reason are blanked this
    // many months after the decision. The company name, outcome and date stay as
    // proof that the request was handled.
    'removal_requests_months' => 12,

    // Claim requests: the claimant's message is removed this many months after the decision.
    'claim_messages_months' => 12,

    // Reports: the reporter's details and the team's resolution note are removed
    // this many months after the report was closed.
    'reports_months' => 24,

    // Error files of company imports (they repeat the invalid records).
    'import_error_files_days' => 30,

    // Failed queue jobs (their payloads hold names and email addresses).
    'failed_jobs_days' => 30,

];
