# Contributing

Thank you for helping with local_coursecode. This plugin is maintained by one person in spare time. Pull requests are reviewed when time allows, and a change may be adapted before it is merged.

## Reporting bugs

Open an issue with the bug report form. Give the Moodle version, PHP version, database, plugin version, the steps to reproduce, what you expected and what happened. Do not report security problems as issues; see SECURITY.md.

## Pull requests

- Open an issue first for larger changes, so the direction can be agreed before you write code.
- Keep a pull request to one topic.
- Add or update PHPUnit tests, and Behat tests where the user interface changes.
- Add a line to CHANGES.md for a change that users notice.

## Coding standard and CI

The code follows the Moodle coding style. The workflow in .github/workflows/ci.yml runs moodle-plugin-ci on every push and pull request:

- phplint, phpcs, phpdoc
- validate, savepoints, mustache, grunt
- phpunit and behat

Run the same checks locally before you open a pull request. A pull request needs a passing CI run.
