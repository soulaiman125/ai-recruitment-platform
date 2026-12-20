# Recruitment preview

The Render blueprint runs React and Laravel in a single Docker web service. It provisions a free PostgreSQL database with external access disabled. The preview database expires on 18 January 2027. Use synthetic data and export anything needed before expiry. The owner should monitor Render deployment logs, /up and database expiry. Automatic deploys are disabled.

## Startup and rollback

The entry point derives a stable application key from a Render-generated secret, runs pending migrations, and seeds only roles. Keep that secret stable. Never load the development seeders on a public service. For a failed release, use the previous healthy image in Render after checking schema compatibility. Restore a verified database export separately if necessary.

## Services

- For transactional email set BREVO_API_KEY and MAIL_FROM_ADDRESS in the service environment using a verified sender. Until configured, registration and recovery stay paused. Check actual inbox delivery, signed links and password reset with an authorized test recipient.
- Configure AI_PROVIDER and the matching GEMINI_API_KEY, OPENAI_API_KEY or OPENROUTER_API_KEY. Review sending candidate data to that provider before enabling it. HTTP fixtures exercise all three vendors without charges.
- Use a private persistent MinIO bucket outside the web container. Set FILESYSTEM_DISK to s3, AWS_ENDPOINT to the HTTPS API origin, AWS_USE_PATH_STYLE_ENDPOINT to true, AWS_DEFAULT_REGION, AWS_BUCKET, AWS_ACCESS_KEY_ID and AWS_SECRET_ACCESS_KEY. Grant limited access to the private-resumes/s3/ prefix. Keep anonymous reads disabled. Local development defaults to private local storage.
- Existing public resumes require a separate migration. Block web access to /storage/resumes first, copy each object into the private prefix, verify the copy, then update file_path. Keep legacy files protected pending approved removal. The new preview starts empty.

## Checks

Use PHP 8.3 or 8.4 and Node 22. Install with composer install and npm ci. Configure a local application key, run npm run build, composer ci:check, composer audit --locked and npm audit. PHPUnit uses SQLite in memory. ResumePrivacyTest uses a fake disk unless TEST_DISPOSABLE_MINIO is explicitly set to 1 with a disposable endpoint and a fresh bucket name. The integration test creates that bucket.
