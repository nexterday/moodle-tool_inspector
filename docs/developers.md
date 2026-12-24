# Guide for developers

Another plugin can explain in Inspector why it blocks or hides something. It registers a check through a hook. Without Inspector
nothing happens, so no dependency is needed.

## 1. Listen to the hook

`db/hooks.php` of your plugin:

```php
$callbacks = [
    [
        'hook' => \tool_inspector\hook\collect_checks::class,
        'callback' => [\local_example\hook_callbacks::class, 'inspector_checks'],
    ],
];
```

`classes/hook_callbacks.php`:

```php
public static function inspector_checks(\tool_inspector\hook\collect_checks $hook): void {
    $hook->add_check(new \local_example\inspector_check());
}
```

## 2. Write the check

```php
namespace local_example;

use tool_inspector\local\check;
use tool_inspector\local\finding;
use tool_inspector\local\subject;

final class inspector_check implements check {
    public function get_name(): string {
        return 'local_example';
    }

    public function applies(string $scope, subject $subject): bool {
        return $scope === check::PERSON && $subject->cm !== null;
    }

    public function is_core_access(): bool {
        // True if the check is needed for whole classes. It then runs for every person and has to be fast.
        return false;
    }

    public function run(subject $subject): array {
        if (!manager::is_locked($subject->cm->id, $subject->user->id)) {
            return [];
        }
        $text = get_string('inspector_locked', 'local_example');
        $finding = new finding('local_example_locked', finding::BLOCK, $text, finding::ACCESS);
        $finding->reply = get_string('inspector_locked_reply', 'local_example');
        return [$finding->evidence('local_example_lock.locked', 1)];
    }
}
```

## Rules for checks

* **Read only.** A check must not change data.
* **Only facts.** Return a cause only if the stored data proves it. Return nothing if you do not know.
* **Rights of the person looking.** Use `$subject->viewer->can($capability, $context)` before you reveal grades, answers or personal
  data. Call `sensitive()` on findings that only people with rights on the whole site may see.
* **Plain text.** Texts are escaped when they are shown.
* **Errors are safe.** An exception does not break the page. Inspector says that the area was not checked.

Findings of other plugins are shown as "Reported by a plugin", never as "Confirmed".

## Status and topic

| Status | Use |
|---|---|
| `finding::BLOCK` | This keeps the person out or stops the use |
| `finding::WARNING` | Damage or something unusual |
| `finding::INFO` | Good to know |
| `finding::OK` | Checked and in order |
| `finding::HINT` | Worth looking at, no cause |

Topics: `ACCESS`, `USE`, `GRADE`, `COMPLETION`, `MESSAGE`, `BLOCKS`, `CONTENT`, `SITE`.

## Structure of the plugin

| Place | Content |
|---|---|
| `classes/local/inspector.php` | Runs the checks and compares the result with Moodle |
| `classes/local/check/` | One class per area |
| `classes/local/util/` | Explains permissions and restrictions, finds missing files, known bugs |
| `classes/local/viewer.php`, `request.php` | What the person looking may see |
| `classes/external/` | Search and class check for the browser |

## Tests

Each cause needs a test that creates the fault and one without it. Permissions and restrictions are also compared with Moodle's own
answer for many random combinations.

```bash
vendor/bin/phpunit --testsuite tool_inspector_testsuite
```
