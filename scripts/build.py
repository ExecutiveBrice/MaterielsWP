#!/usr/bin/env python3
"""Construit le ZIP installable de MaterielsWP avec la bibliothèque standard."""

import sys
from pathlib import Path
from tempfile import TemporaryDirectory
from zipfile import ZIP_DEFLATED, BadZipFile, ZipFile


ROOT = Path(__file__).resolve().parents[1]
SOURCE = ROOT / "materiels-wp"


def build():
    if not (SOURCE / "materiels-wp.php").is_file():
        raise FileNotFoundError("Fichier principal materiels-wp/materiels-wp.php introuvable.")

    destination = ROOT / "dist" / "materiels-wp.zip"
    destination.parent.mkdir(exist_ok=True)
    with TemporaryDirectory(prefix=".build.", dir=destination.parent) as stage:
        archive = Path(stage) / destination.name
        with ZipFile(archive, "w", compression=ZIP_DEFLATED, strict_timestamps=False) as package:
            for source in sorted(SOURCE.rglob("*")):
                if source.is_file() and not source.name.endswith(".DS_Store"):
                    package.write(source, source.relative_to(ROOT).as_posix())

        with ZipFile(archive) as package:
            invalid_file = package.testzip()
            if invalid_file is not None:
                raise BadZipFile(f"Fichier corrompu dans le ZIP : {invalid_file}")

        archive.chmod(0o644)
        archive.replace(destination)

    return destination


if __name__ == "__main__":
    try:
        print(build())
    except (OSError, ValueError, BadZipFile) as error:
        sys.exit(f"Échec du build : {error}")
