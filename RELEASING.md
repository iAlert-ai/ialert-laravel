# Releasing

1. Change `Client::VERSION` in `src/Client.php` and add the version to `CHANGELOG.md`.
2. Run `composer test`, `composer analyse` and `composer format`.
3. Commit, tag and push:

   ```bash
   git commit -am "Release 1.0.1"
   git tag v1.0.1
   git push origin master --tags
   ```

GitLab mirrors the repository to <https://github.com/iAlert-ai/ialert-laravel>, and Packagist reads the tags from there.

## First publication on Packagist (once)

1. Sign in at <https://packagist.org> with the GitHub account that owns `iAlert-ai`.
2. Open **Submit**, enter `https://github.com/iAlert-ai/ialert-laravel` and confirm. This claims the vendor name `ialert`.
3. Allow the Packagist GitHub app for the `iAlert-ai` organization, so that new tags appear by themselves.
4. Check it in an empty Laravel app: `composer require ialert/laravel`.
