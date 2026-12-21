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

- **Module input.** The application supplies SPIR-V bytes through a shader set or an earlier compiler. The driver checks for a nonempty sequence of whole 32-bit words. That check only establishes the length. SPIRV-Cross parses the module inside the PHP process.
- **Trust boundary.** Use application-controlled modules and compiler options. The driver provides no isolation for untrusted shaders. A downstream graphics compiler may also process the generated source.
- **Cache and logs.** Topside can persist compiled shaders and log native error messages. Keep the cache writable only by trusted processes and review diagnostics before sharing them.
- **Reports.** Include the PHP and extension versions, native SPIRV-Cross revision, shader stage, entry point and target options. Use a minimal shareable module in place of proprietary shader code.
