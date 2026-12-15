#!/usr/bin/env python3
"""Publish only R-01/R-02 changes to protocol_sync.php, with guarded rollback.

Use exclusively from a trusted, branch-restricted GitHub Actions workflow.
Never read or modify customer data or application databases.
"""
import base64
import hashlib
import os
from pathlib import Path
import stat
import subprocess
import tempfile
import urllib.error
import urllib.request
import uuid

import paramiko

ROOT = Path(__file__).resolve().parents[2]
BASE_SHA = "3e85d85e9a1325ef63af4eec4b67c506b036d19b"
REVIEWED_SHA = "e8df1a4594c6dbd5afaedb7e165cb32771576dbf"
REMOTE = "public_html/protocol_sync.php"
PRIVATE = "rentmor-control-private"
HOST_PINS = {
    "nJyQovQRMmJEJuzI44hZS/VhZPrOhzRoEyh92Go6TEk",
    "GDfRh92pfMOviF06fYXQSIHQ0OSKwDNOXqzr+Tslrr0",
}


def sha256(value):
    return hashlib.sha256(value).hexdigest()


def blob_sha(value):
    return hashlib.sha1(b"blob " + str(len(value)).encode() + b"\0" + value).hexdigest()


def read(sftp, path):
    info = sftp.lstat(path)
    if not stat.S_ISREG(info.st_mode) or not 1024 <= info.st_size <= 1_000_000:
        raise RuntimeError("Unexpected source type or size")
    with sftp.open(path, "rb") as handle:
        data = handle.read(1_000_001)
    if len(data) != info.st_size:
        raise RuntimeError("Concurrent source read")
    return data


def write(sftp, path, data, mode):
    with sftp.open(path, "wb") as handle:
        handle.write(data)
    sftp.chmod(path, mode)
    with sftp.open(path, "rb") as handle:
        if handle.read(len(data) + 1) != data:
            raise RuntimeError("SFTP readback mismatch")


def patch_candidate(old):
    patch = subprocess.check_output(
        ["git", "diff", "--no-ext-diff", "--no-renames", BASE_SHA, REVIEWED_SHA, "--", "server/protocol_sync.php"],
        cwd=ROOT,
    )
    if b"diff --git a/server/protocol_sync.php b/server/protocol_sync.php" not in patch:
        raise RuntimeError("Expected code diff missing")
    with tempfile.TemporaryDirectory() as folder:
        root = Path(folder)
        (root / "server").mkdir()
        candidate = root / "server" / "protocol_sync.php"
        candidate.write_bytes(old)
        patchfile = root / "approved.patch"
        patchfile.write_bytes(patch)
        subprocess.run(["git", "apply", "--check", str(patchfile)], cwd=root, check=True)
        subprocess.run(["git", "apply", str(patchfile)], cwd=root, check=True)
        new = candidate.read_bytes()
    if new == old or b"create_sync_hash" not in new or b"photos_base64" not in new:
        raise RuntimeError("Required changes missing")
    with tempfile.TemporaryDirectory() as folder:
        test_file = Path(folder) / "protocol_sync.php"
        test_file.write_bytes(new)
        subprocess.run(["php", "-l", str(test_file)], stdout=subprocess.DEVNULL, check=True)
    return new


def check_public():
    req = urllib.request.Request(
        "https://rentmor.pl/protocol_sync.php",
        headers={"Cache-Control": "no-cache", "User-Agent": "RentMor-safe-deploy-check/1"},
    )
    try:
        with urllib.request.urlopen(req, timeout=25) as response:
            code = response.status
            response.read(2048)
    except urllib.error.HTTPError as exc:
        code = exc.code
        exc.read(2048)
    if code >= 500 or code not in (200, 400, 401, 403, 405):
        raise RuntimeError("Unexpected public API HTTP status")
    print("PUBLIC_API_HTTP_CHECK_OK", code)


def main():
    expected = (ROOT / "server" / "protocol_sync.php").read_bytes()
    if blob_sha(expected) != "1b228c976c5127683e796b10ba48103c3d752284":
        raise RuntimeError("Reviewed source changed")
    client = paramiko.Transport((os.environ["FTP_SERVER"], 22222))
    try:
        client.start_client(timeout=25)
        pin = base64.b64encode(hashlib.sha256(client.get_remote_server_key().asbytes()).digest()).decode().rstrip("=")
        if pin not in HOST_PINS:
            raise RuntimeError("Unrecognized server host key")
        client.auth_password(os.environ["FTP_USERNAME"], os.environ["FTP_PASSWORD"], fallback=False)
        sftp = paramiko.SFTPClient.from_transport(client)
        sftp.get_channel().settimeout(50)
        info = sftp.lstat(PRIVATE)
        if not stat.S_ISDIR(info.st_mode) or info.st_mode & 0o077:
            raise RuntimeError("Private backup directory is unsafe")
        old = read(sftp, REMOTE)
        if old == expected:
            print("ALREADY_PUBLISHED_VERIFIED_SHA256", sha256(old))
            check_public()
            return
        new = patch_candidate(old)
        print("REMOTE_CODE_PATCH_PREFLIGHT_OK", sha256(old), sha256(new))
        if new == expected:
            print("REMOTE_SOURCE_BASELINE_MATCHED_REVIEWED_CODE")
        else:
            print("REMOTE_SOURCE_HAS_ADDITIONAL_CONTENT_PRESERVED_BY_EXACT_PATCH")
        backup_dir = PRIVATE + "/protocolsync-" + uuid.uuid4().hex
        sftp.mkdir(backup_dir, mode=0o700)
        print('BACKUP_DIRECTORY_CREATED')
        write(sftp, backup_dir + "/protocol_sync.php.before", old, 0o600)
        print('PRIVATE_BACKUP_VERIFIED')
        write(sftp, backup_dir + "/protocol_sync.php.ready", new, 0o600)
        print('PRIVATE_STAGING_VERIFIED')
        if read(sftp, REMOTE) != old:
            raise RuntimeError("Concurrent production modification: no publishing")
        print('NO_CONCURRENT_CHANGE')
        previous_mode = stat.S_IMODE(sftp.lstat(REMOTE).st_mode)
        if previous_mode & 0o022 or previous_mode not in (0o600, 0o640, 0o644):
            raise RuntimeError("Unexpected source permissions")
        changed = False
        direct_write = False
        try:
            # Prefer atomic replacement. Some SFTP servers reject cross-directory
            # POSIX rename; in that case use the previously deployed, guarded
            # direct-write method. A private verified backup already exists.
            print("ATOMIC_RENAME_STARTED")
            try:
                sftp.posix_rename(backup_dir + "/protocol_sync.php.ready", REMOTE)
                print("ATOMIC_RENAME_DONE")
                changed = True
                sftp.chmod(REMOTE, previous_mode)
            except OSError:
                if read(sftp, REMOTE) != old:
                    raise RuntimeError("Atomic rename failure changed source unexpectedly")
                print("GUARDED_DIRECT_WRITE_FALLBACK")
                direct_write = True
                changed = True
                write(sftp, REMOTE, new, previous_mode)
                print("GUARDED_DIRECT_WRITE_READBACK_OK")
            if read(sftp, REMOTE) != new:
                raise RuntimeError("Published source readback mismatch")
            check_public()
            print("PUBLISHED_BOTH_PROTOCOL_SYNC_FIXES_SHA256", sha256(new))
        except Exception:
            if changed:
                try:
                    if not direct_write and read(sftp, REMOTE) != new:
                        raise RuntimeError("Concurrent change prevents safe rollback")
                    # Direct-write failures can leave a partial file: restore the
                    # exact, privately backed-up source even after a short write.
                    write(sftp, REMOTE, old, previous_mode)
                    if read(sftp, REMOTE) != old:
                        raise RuntimeError("Rollback verification failed")
                    print("ROLLED_BACK_AND_VERIFIED")
                except Exception as rollback_error:
                    print("CRITICAL_ROLLBACK_CHECK_FAILED", type(rollback_error).__name__)
            raise
    finally:
        client.close()


if __name__ == "__main__":
    try:
        main()
    except Exception as error:
        print("DEPLOY_STOPPED", type(error).__name__)
        raise SystemExit(1)
