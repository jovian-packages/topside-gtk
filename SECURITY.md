# Security Policy

## Supported versions

Venusian is pre-1.0. No 0.x release receives security fixes or advisories. Fixes land in the
next release line. Security support starts with 1.0.

| Version | Security fixes |
|---------|----------------|
| < 1.0   | No             |

## Reporting a vulnerability

Please don't open a public issue for a security problem.

Use **Report a vulnerability** on this repository's **Security** tab to report it privately. If that isn't available, email **info@projectsaturnstudios.com**.

Include what you found, the affected version, and steps to reproduce. Reports are read and
weighed for the release line in development. Before 1.0 there is no response-time commitment.

## Security model

- **Input.** Window controllers and text widgets can receive sensitive content. Limit text entry to the intended control and avoid logging typed characters, credentials or raw input events.
- **Media.** GTK or the selected player opens the supplied source. Restrict file paths and network destinations to those the application intends to allow. Keep GTK, codecs and media plugins up to date.
- **Native resources.** Treat window handles and pixel addresses as process-local resources. Keep buffers valid while rendering, respect the row pitch and discard stale handles after detachment.
- **Reports.** Include PHP and extension versions, GTK version, display backend and the affected widget or surface. For media issues name the playback backend and provide a shareable sample without private data.
