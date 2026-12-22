"""Create a private staging review ZIP from the approved runtime tree and QA evidence."""
import argparse
import hashlib
import os
import tempfile
from pathlib import Path
from zipfile import ZipFile, ZIP_DEFLATED

ROOT = Path(__file__).resolve().parents[2]
SEED_HASH = "d5190cbe05e842b4eaa18af0c3b3904bfaadbaab00ebdb184d9c3735b3815fbb"
# Include only the active runtime, authentic educational media, checks, licenses and reports.
PATTERNS = (
    "README.md",
    "code/public/index.php", "code/public/.htaccess", "code/source/.env.example",
    "code/source/README.md", "code/source/index.php", "code/source/router.php", "code/source/sw.js.php",
    "code/source/backend/auth.php", "code/source/backend/config.php", "code/source/backend/database.php",
    "code/source/backend/controllers/AuthController.php", "code/source/backend/controllers/BillingController.php",
    "code/source/api/index.php", "code/source/assets/katex/katex.min.js.php",
    "code/source/assets/katex/*LICENSE*", "code/source/simulators/phet/*.php",
    "code/source/data/textbooks/g[789]_b[12].pdf", "code/source/physics_platform.db",
    "code/source/qcat/layout.html", "code/source/qcat/navigation.json", "code/source/qcat/no-script.css", "code/source/qcat/routes.php", "code/source/qcat/shell.css", "code/source/qcat/shell.js", "code/source/qcat/sw-retire.js", "code/source/qcat/account/*.php", "code/source/qcat/account/*.css",
    "code/source/qcat/art/*.webp", "code/source/qcat/art/*.html", "code/source/qcat/art/*.js", "code/source/qcat/art/*.css",
    "code/source/qcat/event/*.php", "code/source/qcat/event/*.css", "code/source/qcat/learning/*.php",
    "code/source/qcat/learning/*.json", "code/source/qcat/learning/*.css", "code/source/qcat/learning/*.js",
    "code/source/qcat/learning/covers/*.webp", "code/source/qcat/learning/private/junior.pdf", "code/source/qcat/learning/private/olympiad.pdf",
    "code/source/qcat/public-pages/*.html","code/source/qcat/views/*.html","code/source/qcat/type/*.woff2",
    "code/source/qcat/type/fonts.css","code/source/qcat/type/OFL-*.txt",
    "code/staging/*.py","code/staging/*.php","code/staging/*.cjs","code/staging/README.md","code/staging/*.conf.example",
    "code/migrations/*.py","code/migrations/*.sql", "Reports/V3/*.md",
    "Reports/V3/*/*.md","Reports/V3/*/*.json", "Reports/V3/*/*.csv", "Reports/V3/type/*.png",
    "Reports/V3/art/reference-contact.jpg","Reports/V3/event/*.php","Reports/V3/event/*.py",
    "Reports/V3/qa/*.mjs","Reports/V3/qa/browser-evidence/*.png","Reports/V3/qa/browser-evidence/*.json",
    "Reports/V3/learning/*.cjs","Reports/V3/learning/pendulum-native.png",
)

def package(output):
    output = output.resolve()
    if output.exists():
        raise FileExistsError("Select a fresh destination.")
    seed = ROOT / "code/source/physics_platform.db"
    if hashlib.sha256(seed.read_bytes()).hexdigest() != SEED_HASH:
        raise ValueError("The DB must be the pristine sanitized seed.")
    paths = sorted({p for pattern in PATTERNS for p in ROOT.glob(pattern) if p.is_file()})
    for path in paths:
        name = path.name.lower()
        if path.is_symlink() or not path.resolve().is_relative_to(ROOT) or (name.startswith(".env") and name != ".env.example"):
            raise ValueError("Unexpected file in package.")
    output.parent.mkdir(exist_ok=True, parents=True)
    fd, temporary = tempfile.mkstemp(dir=output.parent)
    os.close(fd)
    try:
        with ZipFile(temporary, "w", compression=ZIP_DEFLATED, compresslevel=5) as archive:
            for path in paths:
                archive.write(path, path.relative_to(ROOT).as_posix())
        with ZipFile(temporary) as archive:
            if archive.testzip() is not None:
                raise ValueError("Archive integrity failure.")
        Path(temporary).replace(output)
        print(f"{len(paths)} files verified, {output.stat().st_size} bytes: {output}")
    finally:
        Path(temporary).unlink(missing_ok=True)

if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("output", type=Path)
    package(parser.parse_args().output)

