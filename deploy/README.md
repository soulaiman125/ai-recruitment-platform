# Recruitment preview

The Render blueprint runs React and Laravel in a single Docker web service. It provisions a free PostgreSQL database with external access disabled. The preview database expires on 18 January 2027. Use synthetic data and export anything needed before expiry. The owner should monitor Render deployment logs, /up and database expiry. Automatic deploys are disabled.

## Startup and rollback

The entry point derives a stable application key from a Render-generated secret, runs pending migrations, and seeds roles. Only the approved preview hostname also seeds five labelled practice listings with no employer delivery. Keep that secret stable. Never load the development seeders on a public service. For a failed release, use the previous healthy image in Render after checking schema compatibility. Restore a verified database export separately if necessary.

## Services

- For transactional email set BREVO_API_KEY and MAIL_FROM_ADDRESS in the service environment using a verified sender. Until configured, registration and recovery stay paused. Check actual inbox delivery, signed links and password reset with an authorized test recipient.
- Configure AI_PROVIDER and the matching GEMINI_API_KEY, OPENAI_API_KEY or OPENROUTER_API_KEY. Review sending candidate data to that provider before enabling it. HTTP fixtures exercise all three vendors without charges.
- Use a private persistent MinIO bucket outside the web container. Set FILESYSTEM_DISK to s3, AWS_ENDPOINT to the HTTPS API origin, AWS_USE_PATH_STYLE_ENDPOINT to true, AWS_DEFAULT_REGION, AWS_BUCKET, AWS_ACCESS_KEY_ID and AWS_SECRET_ACCESS_KEY. Grant limited access to the private-resumes/s3/ prefix. Keep anonymous reads disabled. Local development defaults to private local storage.
- Existing public resumes require a separate migration. Block web access to /storage/resumes first, copy each object into the private prefix, verify the copy, then update file_path. Keep legacy files protected pending approved removal. The new preview starts empty.

## Checks

Use PHP 8.3 or 8.4 and Node 22. Install with composer install and npm ci. Configure a local application key, run npm run build, composer ci:check, composer audit --locked and npm audit. PHPUnit uses SQLite in memory. ResumePrivacyTest uses a fake disk unless TEST_DISPOSABLE_MINIO is explicitly set to 1 with a disposable endpoint and a fresh bucket name. The integration test creates that bucket.

## Preview operations

The workspace owner monitors Render health, database expiry and Brevo deliveries. Keep CACHE_STORE=database for the rolling mail limits. Do not clear this store during redeploys. Verification links last 24 hours with one send per address per 24 hours. Password reset requests have a one-hour cooldown. Separate rolling budgets allow 230 confirmations and 60 recovery messages per day. These counters cover this application’s account messages only.

Check the public CV form with a synthetic PHP and Laravel PDF and Rabat. Expect a labelled practice match. A verified candidate can apply to a practice listing without contacting an employer. Keep personal documents off this temporary preview. Run php vendor/bin/phpunit for the disposable database checks.

For a local PHP process with Ollama on the same machine, AI_PROVIDER=ollama uses llama3.2:3b on loopback. Hosted Render cannot access a developer's local model. Without an external key the hosted CV review runs locally on the server using rules.
