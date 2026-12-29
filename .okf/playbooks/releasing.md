---
type: Playbook
title: Releasing
description: One source, five recipes, nine packages; how a recipe is used and what a tag builds.
tags: [venusian, build, release, playbook]
status: draft
generated: { by: claude/opus-5.6, at: 2026-12-28T00:00:00Z }
sources:
  - id: recipe
    resource: ../../bin/recipe
    title: bin/recipe
  - id: workflow
    resource: ../../.github/workflows/release.yml
    title: The release workflow
---

# What is released

| Package | Recipe | Toolkit | Painter |
|---|---|---|---|
| macOS arm64 | `macos` | AppKit | Rasterizer |
| Linux arm64, GTK, GPU | `linux-gtk-gpu` | GTK 4 | Vulkan |
| Linux x86_64, GTK, GPU | `linux-gtk-gpu` | GTK 4 | Vulkan |
| Linux arm64, GTK, CPU | `linux-gtk-cpu` | GTK 4 | Blend2D |
| Linux x86_64, GTK, CPU | `linux-gtk-cpu` | GTK 4 | Blend2D |
| Linux arm64, Qt, GPU | `linux-qt-gpu` | Qt 6 | Vulkan |
| Linux x86_64, Qt, GPU | `linux-qt-gpu` | Qt 6 | Vulkan |
| Linux arm64, Qt, CPU | `linux-qt-cpu` | Qt 6 | Blend2D |
| Linux x86_64, Qt, CPU | `linux-qt-cpu` | Qt 6 | Blend2D |

All are built against thread-safe PHP 8.6. A Linux package is for Ubuntu 24.04 and 26.04 both.

# A recipe

A recipe is `composer.<recipe>.json` and `.env.<recipe>`. The manifests differ in their `jovian/*` packages and those packages' path repositories, and in nothing else; `tests/Unit/RecipesTest.php` holds them to it. A package every build needs is added to all five and to `composer.json`.

`bin/recipe` writes the chosen manifest to `composer.json` and its engines into `.env`, and removes a `composer.lock` made for another recipe. `--published` leaves the path repositories out, so every package comes from Packagist.[^recipe]

`composer.json` is committed as the `macos` recipe.

# Steps

1. **Set the version** in `build.json` and `APP_VERSION` in `.env.example`.
2. **Tag it** `v<version>`. The workflow builds the nine packages and publishes them with the tag. A tag that is not the version in `build.json` stops it.[^workflow]

macOS is built only on the Mac that the repository variable `RUNNER_MACOS_15` names. With no Mac named, nothing is released.

[^recipe]: bin/recipe
[^workflow]: .github/workflows/release.yml
