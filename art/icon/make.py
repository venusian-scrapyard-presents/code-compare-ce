#!/usr/bin/env python3
"""CodeCompare's icon, in each of its grounds.

    python3 make.py build            write every variant's layers and export its platform files
    python3 make.py use <variant>    make one variant the app's icon: copies its files into current/
    python3 make.py list             the variants, and which one is current

The mark is one drawing; a variant is a ground colour and the colour of the mark's accent line.
Add a variant by adding an entry to VARIANTS. Exports are made by the iconsmith tool.
"""

import shutil
import subprocess
import sys
from pathlib import Path

HERE = Path(__file__).resolve().parent
TOOL = Path.home() / ".claude" / "skills" / "iconsmith" / "scripts" / "iconsmith.py"
APP_ID = "com.projectsaturnstudios.codecompare-ce"

# name: (ground top, ground bottom, accent line top, accent line bottom)
VARIANTS = {
    "forest": ("#2a9a72", "#136046", "#11553e", "#083626"),
    "indigo": ("#4a5bd6", "#2b3795", "#2fc4b2", "#0f9486"),
    "blue": ("#3d9bff", "#1763d6", "#17407a", "#0b2347"),
}


def svg(body, definitions=""):
    return (f'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1024 1024">'
            f'<defs>{definitions}</defs>{body}</svg>\n')


def fall(name, top, bottom):
    return (f'<linearGradient id="{name}" x1="0" y1="0" x2="0" y2="1">'
            f'<stop offset="0" stop-color="{top}"/><stop offset="1" stop-color="{bottom}"/></linearGradient>')


def layers(ground_top, ground_bottom, line_top, line_bottom, small):
    """The drawing as named layers, bottom to top. The small drawing is larger in its tile and has one line."""
    grow = 'transform="translate(512 512) scale(1.1) translate(-512 -512)"' if small else ""
    lines = (
        f'<rect x="556" y="344" width="196" height="88" rx="44" fill="url(#line)"/>' if small else
        f'<rect x="556" y="360" width="176" height="52" rx="26" fill="url(#line)"/>'
        f'<rect x="556" y="448" width="110" height="52" rx="26" fill="#aab3bd"/>'
    )
    return {
        "background.svg": svg('<rect width="1024" height="1024" fill="url(#ground)"/>',
                              fall("ground", ground_top, ground_bottom)),
        "10-halo.svg": svg(
            f'<g {grow}><circle cx="512" cy="534" r="340" fill="url(#halo)"/></g>',
            '<radialGradient id="halo"><stop offset="0.78" stop-color="#05100c" stop-opacity="0.42"/>'
            '<stop offset="1" stop-color="#05100c" stop-opacity="0"/></radialGradient>'),
        "20-left.svg": svg(
            f'<g {grow}><path d="M548 222.23 A292 292 0 1 0 548 801.77 Z" fill="url(#pale)"/></g>',
            fall("pale", "#f1f3f6", "#cfd5dc")),
        "25-shade.svg": svg(
            f'<g {grow}><path d="M476 222.23 A292 292 0 0 0 406 239.92 L406 784.08 A292 292 0 0 0 476 801.77 Z" '
            f'fill="url(#shade)"/></g>',
            '<linearGradient id="shade" x1="0" y1="0" x2="1" y2="0">'
            '<stop offset="0" stop-color="#0b1116" stop-opacity="0"/>'
            '<stop offset="1" stop-color="#0b1116" stop-opacity="0.30"/></linearGradient>'),
        "30-right.svg": svg(
            f'<g {grow}><path d="M476 222.23 A292 292 0 1 1 476 801.77 Z" fill="url(#white)"/></g>',
            fall("white", "#ffffff", "#e3e7ec")),
        "40-lines.svg": svg(f'<g {grow}>{lines}</g>', fall("line", line_top, line_bottom)),
    }


SYMBOLIC = (
    '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16">'
    '<path fill="currentColor" fill-rule="evenodd" d="M7 1.07 A7 7 0 0 0 7 14.93 Z '
    'M9 1.07 A7 7 0 0 1 9 14.93 Z M10 5 h3 v2 h-3 Z"/></svg>\n'
)


def tool(*arguments):
    result = subprocess.run([sys.executable, str(TOOL), *[str(a) for a in arguments]])
    return result.returncode


def build():
    if not TOOL.is_file():
        sys.exit(f"make.py: the iconsmith tool is not at {TOOL}")
    failed = []
    for name, colours in VARIANTS.items():
        folder = HERE / "variants" / name
        for part, small in (("master", False), ("small", True)):
            target = folder / part
            if target.exists():
                shutil.rmtree(target)
            target.mkdir(parents=True)
            for file, text in layers(*colours, small).items():
                (target / file).write_text(text, encoding="utf-8")
        (folder / "symbolic.svg").write_text(SYMBOLIC, encoding="utf-8")
        print(f"== {name}")
        for command in (("macos", folder), ("icon-bundle", folder, "--name", "AppIcon"),
                        ("linux", folder, "--id", APP_ID)):
            if tool(*command) != 0:
                sys.exit(f"make.py: {command[0]} failed for {name}")
        if tool("check", folder) != 0:
            failed.append(name)
    if failed:
        sys.exit(f"make.py: check failed for {', '.join(failed)}")


def use(name):
    if name not in VARIANTS:
        sys.exit(f"make.py: no variant called {name}; there are {', '.join(VARIANTS)}")
    out = HERE / "variants" / name / "out"
    if not (out / "macos" / "AppIcon.icns").is_file():
        sys.exit(f"make.py: {name} has not been built; run `python3 make.py build` first")
    current = HERE / "current"
    if current.exists():
        shutil.rmtree(current)
    current.mkdir()
    shutil.copyfile(out / "macos" / "AppIcon.icns", current / "AppIcon.icns")
    shutil.copyfile(out / "macos" / "AppIcon-1024.png", current / "icon.png")
    shutil.copytree(out / "macos" / "AppIcon.icon", current / "AppIcon.icon")
    shutil.copytree(out / "linux" / "hicolor", current / "hicolor")
    (current / "VARIANT").write_text(name + "\n", encoding="utf-8")
    print(f"current/ now holds the {name} icon")


def listing():
    marker = HERE / "current" / "VARIANT"
    chosen = marker.read_text(encoding="utf-8").strip() if marker.is_file() else None
    for name in VARIANTS:
        print(f"{'*' if name == chosen else ' '} {name}")


def main():
    arguments = sys.argv[1:]
    if arguments == ["build"]:
        build()
    elif len(arguments) == 2 and arguments[0] == "use":
        use(arguments[1])
    elif arguments == ["list"]:
        listing()
    else:
        sys.exit(__doc__)


if __name__ == "__main__":
    main()
