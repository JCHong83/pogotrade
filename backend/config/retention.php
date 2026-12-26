<?php

// How long personal data is kept once it's no longer needed (GDPR Art. 5(1)(e),
// PIPA Art. 21). `php artisan privacy:prune` runs daily (routes/console.php) and
// applies these; the privacy policy states the same periods.

return [

    // Removal requests: the requester's name, email and reason are blanked this
    // many months after the decision. The company name, outcome and date stay as
    // proof that the request was handled.
    'removal_requests_months' => 12,

    // Removal requests whose requester never opened the confirmation link: deleted
    // after this many days (the link expires after 7).
    'unconfirmed_removal_requests_days' => 14,

    // Claim requests: the claimant's name, role, company email, VAT and registration
    // numbers are removed this many months after the decision.
    'claim_messages_months' => 12,

    // Claim documents (registry extract and identity document): deleted this many
    // days after the decision. Long enough to look again if a decision is disputed.
    'claim_documents_days' => 30,

    // Reports: the reporter's details and the team's resolution note are removed
    // this many months after the report was closed.
    'reports_months' => 24,

    // Error files of company imports (they repeat the invalid records).
    'import_error_files_days' => 30,

    // The admin audit log (who changed what in the admin panel, with their IP address).
    'admin_audits_months' => 24,

    // Failed queue jobs (their payloads hold names and email addresses).
    'failed_jobs_days' => 30,

];
