#!/usr/bin/env python3
"""Guarded GitHub Actions publisher for reviewed, explicitly selected RentMor releases.

The manifest identifies exact reviewed Git commits and an allowlist of source files.
Git's context patch is applied to the LIVE version (not replaced by a stale repo copy).
No customer records, private configuration, or credentials are copied into GitHub.
"""
import argparse
import base64
import hashlib
import json
import os
from pathlib import Path
import re
import stat
import subprocess
import tempfile
import urllib.error
import urllib.request
import uuid

ROOT = Path(__file__).resolve().parents[2]
MANIFEST = ROOT / "deployment" / "rentmor-publish" / "release.json"
# Existing host keys, reused from the project's previously successful SSH deployment.
HOST_KEY_SHA256 = {
    "nJyQovQRMmJEJuzI44hZS/VhZPrOhzRoEyh92Go6TEk",
    "GDfRh92pfMOviF06fYXQSIHQ0OSKwDNOXqzr+Tslrr0",
}
MAX_BYTES = 2_000_000


def run(args, *, input_bytes=None, cwd=ROOT):
    return subprocess.run(
        args, input=input_bytes, cwd=cwd,
        stdout=subprocess.PIPE, stderr=subprocess.PIPE, check=True,
    ).stdout


def digest(data):
    return hashlib.sha256(data).hexdigest()


def approved_path(path):
    if not isinstance(path, str) or not re.fullmatch(
        r"server/[a-zA-Z0-9_-]+(?:/[a-zA-Z0-9_-]+)*\.(?:php|js|css)", path
    ):
        raise ValueError("Unsupported publication path")
    basename = path.rsplit("/", 1)[-1].lower()
    if any(term in basename for term in
           ("private", "secret", "config", "password", "credential",
            "data.json", "stats.json", "messages.json", "backup")):
        raise ValueError("Private or data file is not publishable")
    return path


def prepare(release_id):
    if not re.fullmatch(r"[a-z0-9-]{1,72}", release_id):
        raise ValueError("Unsafe release identifier")
    manifest = json.loads(MANIFEST.read_text(encoding="utf-8"))
    if manifest.get("release_id") != release_id:
        raise ValueError("Release ID does not match the reviewed manifest")
    base = manifest.get("base_commit")
    target = manifest.get("target_commit")
    if not all(isinstance(v, str) and re.fullmatch(r"[a-f0-9]{40}", v)
               for v in (base, target)):
        raise ValueError("Expected full, immutable Git commit hashes")
    files = manifest.get("files")
    if not isinstance(files, list) or not 1 <= len(files) <= 10:
        raise ValueError("Release must specify 1-10 files")
    if len(files) != len(set(files)):
        raise ValueError("Duplicate release paths")
    files = [approved_path(p) for p in files]
    run(["git", "cat-file", "-e", base + "^{commit}"])
    run(["git", "cat-file", "-e", target + "^{commit}"])
    run(["git", "merge-base", "--is-ancestor", base, target])
    run(["git", "merge-base", "--is-ancestor", target, "origin/main"])
    changed = run(["git", "diff", "--name-only", base, target, "--", "server"]).decode().splitlines()
    if sorted(changed) != sorted(files):
        raise ValueError("Manifest does not exactly match changed server files")

    result = []
    for path in files:
        old = run(["git", "show", base + ":" + path])
        new = run(["git", "show", target + ":" + path])
        if not old or old == new or len(new) > MAX_BYTES:
            raise ValueError("Invalid source change")
        patch = run(["git", "diff", "--no-ext-diff", "--no-renames",
                     "--unified=3", base, target, "--", path])
        if not patch or b"GIT binary patch" in patch:
            raise ValueError("Only reviewed text patches are supported")
        verified = apply_patch(old, path, patch)
        if verified != new:
            raise ValueError("Patch self-test does not reproduce the reviewed target")
        result.append((path, patch))
    print("RELEASE_PATCHES_AND_GIT_HISTORY_VERIFIED files=" + str(len(result)))
    return result


def apply_patch(source, path, patch):
    with tempfile.TemporaryDirectory(prefix="rentmor-patch-") as folder:
        file_path = Path(folder) / path
        file_path.parent.mkdir(parents=True, exist_ok=True)
        file_path.write_bytes(source)
        run(["git", "apply", "--check", "--whitespace=nowarn", "-"],
            input_bytes=patch, cwd=folder)
        run(["git", "apply", "--whitespace=nowarn", "-"],
            input_bytes=patch, cwd=folder)
        return file_path.read_bytes()


def read_remote(sftp, path, *, allow_empty=False):
    info = sftp.lstat(path)
    if not stat.S_ISREG(info.st_mode) or info.st_size > MAX_BYTES or (info.st_size == 0 and not allow_empty):
        raise ValueError("Remote file is missing, linked or outside safe size")
    with sftp.open(path, "rb") as handle:
        data = handle.read(MAX_BYTES + 1)
    if len(data) != info.st_size:
        raise ValueError("Remote source changed during read")
    return data


def put_remote(sftp, path, content, mode):
    with sftp.open(path, "wb") as handle:
        handle.write(content)
        handle.flush()
    sftp.chmod(path, mode)
    if read_remote(sftp, path) != content:
        raise RuntimeError("SFTP readback verification failed")


def php_lint(content):
    with tempfile.NamedTemporaryFile(suffix=".php") as file:
        file.write(content)
        file.flush()
        run(["php", "-l", file.name])


def verify_public_api():
    for path, expected in (("", 200), ("protocol_sync.php", 401)):
        request = urllib.request.Request(
            "https://rentmor.pl/" + path,
            headers={"Cache-Control": "no-store", "User-Agent": "RentMor-Release-Check"},
        )
        try:
            with urllib.request.urlopen(request, timeout=25) as response:
                status = response.status
                body = response.read(500000)
        except urllib.error.HTTPError as error:
            status = error.code
            body = error.read(500000)
        if status != expected or b"Fatal error" in body:
            raise RuntimeError("Public HTTP/API verification failed: " + path)
        if path:
            try:
                parsed = json.loads(body)
            except (ValueError, UnicodeDecodeError):
                raise RuntimeError("API returned invalid JSON")
            if parsed.get("ok") is not False:
                raise RuntimeError("Unauthenticated API must deny access")


def publish(patches, release_id):
    import paramiko

    transport = paramiko.Transport((os.environ["FTP_SERVER"], 22222))
    try:
        transport.start_client(timeout=25)
        actual_pin = base64.b64encode(hashlib.sha256(
            transport.get_remote_server_key().asbytes()
        ).digest()).decode().rstrip("=")
        if actual_pin not in HOST_KEY_SHA256:
            raise RuntimeError("Unexpected hosting SSH host key")
        transport.auth_password(
            os.environ["FTP_USERNAME"], os.environ["FTP_PASSWORD"], fallback=False
        )
        sftp = paramiko.SFTPClient.from_transport(transport)
        sftp.get_channel().settimeout(45)
        private_root = "rentmor-control-private"
        private_meta = sftp.lstat(private_root)
        if not stat.S_ISDIR(private_meta.st_mode) or private_meta.st_mode & 0o077:
            raise RuntimeError("Unsafe private-backup directory permissions")
        changes = []
        for path, patch in patches:
            remote = "public_html/" + path[len("server/"):]
            old = read_remote(sftp, remote)
            try:
                new = apply_patch(old, path, patch)
            except subprocess.CalledProcessError:
                # Also recognise an already applied release without another write.
                with tempfile.TemporaryDirectory() as folder:
                    f = Path(folder) / path
                    f.parent.mkdir(parents=True)
                    f.write_bytes(old)
                    reverse = subprocess.run(
                        ["git", "apply", "--reverse", "--check", "-"],
                        input=patch, cwd=folder,
                        stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL,
                    )
                if reverse.returncode == 0:
                    print("RELEASE_ALREADY_PRESENT " + path)
                    continue
                raise RuntimeError("Live source differs from reviewed patch; nothing published")
            if new == old:
                continue
            if path.endswith(".php"):
                php_lint(new)
            changes.append((remote, old, new))
        if not changes:
            verify_public_api()
            print("RELEASE_NO_NEW_WRITES_ALREADY_PRESENT")
            return

        folder = private_root + "/release-" + release_id + "-" + uuid.uuid4().hex
        sftp.mkdir(folder, mode=0o700)
        sftp.chmod(folder, 0o700)
        if sftp.lstat(folder).st_mode & 0o077:
            raise RuntimeError("Backup directory has unsafe permissions")
        for remote, old, new in changes:
            put_remote(sftp, folder + "/" + Path(remote).name + ".before", old, 0o600)
        print("PRIVATE_BACKUPS_VERIFIED count=" + str(len(changes)))

        applied = []
        try:
            for remote, old, new in changes:
                if read_remote(sftp, remote) != old:
                    raise RuntimeError("Source changed after preflight; deployment stopped")
                applied.append((remote, old, new))
                put_remote(sftp, remote, new, 0o644)
            verify_public_api()
        except Exception:
            # Restore only our own writes. Never overwrite an unrelated concurrent edit.
            for remote, old, new in reversed(applied):
                current = read_remote(sftp, remote, allow_empty=True)
                if current != old:
                    if current != new and not new.startswith(current):
                        raise RuntimeError(
                            "Concurrent change prevents automatic rollback; private backup retained"
                        ) from None
                    put_remote(sftp, remote, old, 0o644)
            print("RELEASE_ROLLBACK_VERIFIED")
            raise
        print("RELEASE_PUBLICATION_SUCCESS id=" + release_id +
              " files=" + str(len(changes)) + " readback=verified api=verified")
    finally:
        transport.close()


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--check-only", action="store_true")
    parser.add_argument("--publish", action="store_true")
    parser.add_argument("--release-id", required=True)
    args = parser.parse_args()
    if args.check_only == args.publish:
        raise ValueError("Choose exactly one operation")
    patches = prepare(args.release_id)
    if args.publish:
        publish(patches, args.release_id)


if __name__ == "__main__":
    try:
        main()
    except Exception as exc:
        # Do not print any remote source or credentials in the public Actions log.
        print("RENTMOR_DEPLOY_STOPPED " + type(exc).__name__ + ": " + str(exc))
        raise SystemExit(1)
