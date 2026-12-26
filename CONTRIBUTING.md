# Contributing

Bug reports, proposals and pull requests are welcome. Everyone taking part follows the
[code of conduct](CODE_OF_CONDUCT.md).

## Reporting problems and proposing changes

Use the [issue forms](https://github.com/nexterday/moodle-tool_inspector/issues/new/choose). For larger changes, open an issue before writing code, so the approach can be
agreed first. Security problems are reported privately, see [SECURITY.md](SECURITY.md).

## Pull requests

1. Fork the repository and create a branch from `main`, named `fix/<topic>` or `feature/<topic>`.
2. Limit the change to one topic.
3. Follow the [Moodle coding style](https://moodledev.io/general/development/policies/codingstyle). Add language strings to
   `lang/en/tool_inspector.php`, in alphabetical order.
4. Add or update PHPUnit or Behat tests for the changed behaviour. A new cause needs a test that creates the fault and one
   without the fault. See the [developer guide](docs/developers.md).
5. Update `CHANGELOG.md`, and `UPGRADING.md` for changes to an API or the database.
6. Open a pull request against `main`. Describe what it changes and how it was tested.

Continuous integration runs [moodle-plugin-ci](https://moodlehq.github.io/moodle-plugin-ci/) on every pull request. All
required checks have to pass before a change is merged. The maintainer merges pull requests as squash commits.

## Running the tests

From the Moodle root, after setting up
[PHPUnit](https://moodledev.io/general/development/tools/phpunit) and
[Behat](https://moodledev.io/general/development/tools/behat):

```bash
vendor/bin/phpunit --testsuite tool_inspector_testsuite
vendor/bin/behat --config <behat.yml of the site> --tags @tool_inspector
```

What to try by hand is in the [test plan](docs/TEST_PLAN.md). Every fixed bug adds or changes a case there.

## License

Contributions are accepted under the GNU General Public License v3 or later, the license of this project.
