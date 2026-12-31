# Contributing

Bug reports, proposals and pull requests are welcome. Everyone taking part follows the
[code of conduct](CODE_OF_CONDUCT.md).

## Reporting problems and proposing changes

Use the [issue forms](https://github.com/Fliega/MMSS/issues/new/choose). For larger changes, open an issue before writing code, so the approach can be
agreed first. Security problems are reported privately, see [SECURITY.md](SECURITY.md).

## Pull requests

1. Fork the repository and create a branch from `main`, named `fix/<topic>` or `feature/<topic>`.
2. Limit the change to one topic.
3. Follow the [Moodle coding style](https://moodledev.io/general/development/policies/codingstyle).
4. Add or update PHPUnit, Behat or JavaScript tests for the changed behaviour.
5. Update the `CHANGES.md` of the plugin, and `UPGRADING.md` for changes to an API or the database.
6. Go through the cases of the [test plan](docs/TEST_PLAN.md) that belong to the change, and add a case for a new one.
7. Open a pull request against `main`. Describe what it changes and how it was tested.

Continuous integration runs [moodle-plugin-ci](https://moodlehq.github.io/moodle-plugin-ci/) on every pull request. All
required checks have to pass before a change is merged. The maintainer merges pull requests as squash commits.

## Running the tests

From the Moodle root, after setting up
[PHPUnit](https://moodledev.io/general/development/tools/phpunit) and [Behat](https://moodledev.io/general/development/tools/behat):

```bash
vendor/bin/phpunit --testsuite local_gradeflow_testsuite
php admin/tool/behat/cli/run.php --tags=@local_gradeflow
```

Use `local_courseforge` or `local_pulseboard` for the other two. The JavaScript tests need Node 22.15 or newer and no Moodle. From the root
of this repository:

```bash
node --test '*/tests/js/*.test.mjs'
```

## License

Contributions are accepted under the GNU General Public License v3 or later, the license of this project.
