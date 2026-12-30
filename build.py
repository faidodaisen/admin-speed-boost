#!/usr/bin/env python3
"""Builds the two packages from the committed files.

    python build.py [ref]           both packages (default ref: HEAD)
    python build.py --notes         release notes for the current version

dist/fd-admin-speedboost-<version>.zip   plugin directory package
dist/wp-admin-speedboost-<version>.zip   GitHub package: same code plus the
                                         updater, in the folder existing sites use
"""
import os
import re
import subprocess
import sys
import zipfile

ROOT = os.path.dirname(os.path.abspath(__file__))
MAIN = 'fd-admin-speedboost.php'
SHIP = (MAIN, 'uninstall.php', 'readme.txt', 'includes/', 'modules/', 'assets/')
GITHUB_FILES = {
    'github/edition.php': 'includes/edition.php',
    'github/class-updater.php': 'includes/class-updater.php',
    'github/splash-default.jpg': 'assets/login/splash-default.jpg',
}
REPO = 'https://github.com/faidodaisen/admin-speed-boost'


def git(*args):
    return subprocess.run(['git', '-C', ROOT, *args], check=True, stdout=subprocess.PIPE).stdout


def replace_once(text, old, new):
    if text.count(old) != 1:
        raise SystemExit('build: expected exactly one %r' % old)
    return text.replace(old, new)


def version(main):
    header = re.search(r'^ \* Version:\s*(\S+)', main, re.M).group(1)
    const = re.search(r"define\( 'WPASB_VERSION', '([^']+)'", main).group(1)
    if header != const:
        raise SystemExit('build: header version %s, constant %s' % (header, const))
    return header


def github_main(main):
    main = replace_once(main, ' * Description: ', ' * Plugin URI:        %s\n * Description: ' % REPO)
    main = replace_once(main, ' * Text Domain:       fd-admin-speedboost\n',
                        ' * Text Domain:       fd-admin-speedboost\n * Update URI:        %s\n' % REPO)
    return replace_once(main, "require_once WPASB_DIR . 'includes/class-plugin.php';\n",
                        "require_once WPASB_DIR . 'includes/class-plugin.php';\n"
                        "require_once WPASB_DIR . 'includes/edition.php';\n")


def github_readme(readme):
    readme = replace_once(readme, 'It contacts no outside service and never',
                          'This is the GitHub edition. It asks api.github.com for new versions of itself, '
                          'at most every six hours, and contacts no other service. It never')
    return replace_once(readme, '* First release on WordPress.org.',
                        '* See %s/releases for what changed.' % REPO)


def write_zip(slug, ver, files):
    dist = os.path.join(ROOT, 'dist')
    os.makedirs(dist, exist_ok=True)
    path = os.path.join(dist, '%s-%s.zip' % (slug, ver))
    with zipfile.ZipFile(path, 'w', zipfile.ZIP_DEFLATED) as z:
        for name in sorted(files):
            info = zipfile.ZipInfo('%s/%s' % (slug, name), (2026, 1, 1, 0, 0, 0))
            info.compress_type = zipfile.ZIP_DEFLATED
            info.external_attr = 0o644 << 16
            z.writestr(info, files[name])
    print('%s  %d files  %d KB' % (os.path.relpath(path, ROOT), len(files), os.path.getsize(path) // 1024))


def main():
    if '--notes' in sys.argv:
        ver = version(git('show', 'HEAD:' + MAIN).decode())
        log = git('show', 'HEAD:CHANGELOG.md').decode()
        found = re.search(r'^## %s\n+(.*?)(?=^## |\Z)' % re.escape(ver), log, re.M | re.S)
        if not found:
            raise SystemExit('build: CHANGELOG.md has no section for %s' % ver)
        print(found.group(1).strip())
        return

    ref = sys.argv[1] if len(sys.argv) > 1 else 'HEAD'
    names = git('ls-tree', '-r', '--name-only', ref).decode().split('\n')
    files = {n: git('show', '%s:%s' % (ref, n)) for n in names if n.startswith(SHIP)}
    source = files[MAIN].decode()
    ver = version(source)
    readme = files['readme.txt'].decode()
    if 'Stable tag: %s\n' % ver not in readme:
        raise SystemExit('build: readme.txt Stable tag is not %s' % ver)

    write_zip('fd-admin-speedboost', ver, files)

    github = dict(files)
    del github[MAIN]
    github['wp-admin-speedboost.php'] = github_main(source).encode()
    github['readme.txt'] = github_readme(readme).encode()
    for src, dst in GITHUB_FILES.items():
        github[dst] = git('show', '%s:%s' % (ref, src))
    write_zip('wp-admin-speedboost', ver, github)


if __name__ == '__main__':
    main()
