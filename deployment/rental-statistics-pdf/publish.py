"""Publish the signed PDF update and verify both public installer URLs."""

import base64
import hashlib
import json
import os
from pathlib import Path
import stat
import subprocess
import sys
import tempfile
import urllib.request
import uuid
import zipfile

import paramiko

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(ROOT / 'deployment' / 'apk-download'))
from publish import PINS, put, read, sha

VERSION = '1.7.41'
CODE = 56
BASE = '3e85d85e9a1325ef63af4eec4b67c506b036d19b'
PREVIOUS_SHA = 'e050dab7d595fe7e80b000a89d55239ae8714d4e9d69fb837856c6332af22969'
PRIVATE = 'rentmor-control-private'
NOTES = ('CONTINUE-RENTMOR.md', 'RENTMOR-PROJECT-LOG.md')


def certify(previous, apk_path):
    tools = Path(os.environ['ANDROID_HOME']) / 'build-tools'
    signer = sorted(tools.glob('*/apksigner'))[-1]
    aapt = sorted(tools.glob('*/aapt'))[-1]

    def certificates(path):
        output = subprocess.check_output([signer, 'verify', '--print-certs', path], text=True)
        return [line for line in output.splitlines() if 'certificate SHA-256 digest:' in line]

    with tempfile.TemporaryDirectory() as work:
        old_apk = Path(work) / 'previous.apk'
        old_apk.write_bytes(previous)
        old_certs = certificates(old_apk)
        if not old_certs or old_certs != certificates(apk_path):
            raise RuntimeError('Signing certificate differs from the published APK')

    package = subprocess.check_output([aapt, 'dump', 'badging', apk_path], text=True).splitlines()[0]
    expected = ("name='pl.rentmor.protokol'", f"versionCode='{CODE}'", f"versionName='{VERSION}'")
    if not all(token in package for token in expected):
        raise RuntimeError('Unexpected APK package or version')
    with zipfile.ZipFile(apk_path) as apk:
        dex = b''.join(apk.read(name) for name in apk.namelist() if name.endswith('.dex'))
    if not all(name in dex for name in (b'RentalStatisticsPdf', b'RentalStatisticsReport',
                                        b'RentalReportPeriodDialog', b'BookingOptionsEditor')):
        raise RuntimeError('Required app features missing from the signed APK')


def private_directory(sftp, path):
    info = sftp.lstat(path)
    if not stat.S_ISDIR(info.st_mode) or stat.S_IMODE(info.st_mode) != 0o700:
        raise RuntimeError('Private release directory permissions differ')


def replace_checked(sftp, backup, changes, verify):
    for path, before, _after, _mode in changes:
        put(sftp, f'{backup}/{Path(path).name}.before', before, 0o600)

    attempted = []
    try:
        for path, before, after, mode in changes:
            if read(sftp, path) != (before, mode):
                raise RuntimeError(f'Concurrent update of {Path(path).name}')
            attempted.append((path, before, after, mode))
            put(sftp, path, after, mode)
        for path, _before, after, mode in changes:
            if read(sftp, path) != (after, mode):
                raise RuntimeError(f'Readback failed for {Path(path).name}')
        verify()
    except Exception:
        for path, before, after, mode in reversed(attempted):
            current, current_mode = read(sftp, path)
            if current_mode != mode or current not in (before, after):
                raise RuntimeError(f'Concurrent update blocks restoration of {Path(path).name}') from None
            if current == after:
                put(sftp, path, before, mode)
        raise


def verify_public(apk):
    for path in ('download-app.php', 'RentMor.apk'):
        request = urllib.request.Request(
            f'https://rentmor.pl/{path}?release={CODE}&verify={uuid.uuid4().hex}',
            headers={'Cache-Control': 'no-cache'},
        )
        with urllib.request.urlopen(request, timeout=60) as response:
            if response.read(len(apk) + 1) != apk:
                raise RuntimeError(f'Public APK differs at {path}')
            if path == 'download-app.php' and (
                'no-store' not in response.headers.get('Cache-Control', '')
                or response.headers.get_content_type() != 'application/vnd.android.package-archive'
                or f'filename="RentMor-{VERSION}.apk"' not in response.headers.get('Content-Disposition', '')
            ):
                raise RuntimeError('Public installer headers differ')


def sync_progress(sftp, backup, digest):
    folder = f'{PRIVATE}/progress'
    private_directory(sftp, folder)
    run = os.environ['GITHUB_RUN_ID']
    summary = (
        f'\nOpublikowano RentMor Android {VERSION} ({CODE}). '
        f'[Wydanie](https://github.com/Domiono/Protokol/actions/runs/{run}) potwierdziło '
        'testy Androida, zgodność podpisu, kopię poprzedniego instalatora i odczyt zwrotny '
        f'APK na hostingu i pod oboma publicznymi adresami. SHA256 `{digest}`. '
        f'[Pobierz APK](https://rentmor.pl/download-app.php?release={CODE}). '
        'Sprawdzenie zapisu PDF na fizycznym telefonie do potwierdzenia.\n'
    ).encode()
    changes = []
    for name in NOTES:
        path = f'{folder}/{name}'
        before, mode = read(sftp, path)
        prepared = (ROOT / 'docs' / name).read_bytes()
        heading, body = prepared.split(b'\n\n', 1)
        after = heading + b'\n' + summary + b'\n' + body
        baseline = subprocess.check_output(['git', 'show', f'{BASE}:docs/{name}'], cwd=ROOT)
        if mode != 0o600 or before not in (baseline, prepared, after):
            raise RuntimeError('Private progress changed since the repository baseline')
        if before != after:
            changes.append((path, before, after, 0o600))
    replace_checked(sftp, backup, changes, lambda: None)
    print('RENTMOR_1_7_41_TWO_PROGRESS_FILES_VERIFIED')


def publish(sftp):
    private_directory(sftp, PRIVATE)
    apk_path = ROOT / 'app/build/outputs/apk/release/app-release.apk'
    apk = apk_path.read_bytes()
    apk_path_remote = 'public_html/RentMor.apk'
    metadata_path = 'public_html/app-release.json'
    previous, apk_mode = read(sftp, apk_path_remote)
    old_meta, meta_mode = read(sftp, metadata_path)
    if (sha(previous) != PREVIOUS_SHA or json.loads(old_meta) != {
        'version': '1.7.40', 'version_code': 55, 'sha256': PREVIOUS_SHA, 'size': len(previous)
    }):
        raise RuntimeError('Published version changed from the verified 1.7.40 baseline')
    certify(previous, apk_path)
    digest = sha(apk)
    metadata = json.dumps({'version': VERSION, 'version_code': CODE, 'sha256': digest,
                           'size': len(apk)}, indent=2).encode() + b'\n'
    backup = f'{PRIVATE}/rental-statistics-pdf-{uuid.uuid4().hex}'
    sftp.mkdir(backup, mode=0o700)
    private_directory(sftp, backup)
    changes = [(apk_path_remote, previous, apk, apk_mode), (metadata_path, old_meta, metadata, meta_mode)]
    replace_checked(sftp, backup, changes, lambda: verify_public(apk))
    print(f'RENTMOR_PUBLISHED_{VERSION}_CODE{CODE}_SAME_SIGNER_PUBLIC_READBACK_SHA256={digest}')
    try:
        sync_progress(sftp, backup, digest)
    except Exception as error:
        print(f'::warning::Private progress sync failed ({type(error).__name__}): {error}')


def main():
    transport = paramiko.Transport((os.environ['FTP_SERVER'], 22222))
    try:
        transport.start_client(timeout=25)
        remote_key = transport.get_remote_server_key().asbytes()
        pin = base64.b64encode(hashlib.sha256(remote_key).digest()).decode().rstrip('=')
        if pin not in PINS:
            raise RuntimeError('Hosting key pin mismatch')
        transport.auth_password(os.environ['FTP_USERNAME'], os.environ['FTP_PASSWORD'], fallback=False)
        with paramiko.SFTPClient.from_transport(transport) as sftp:
            sftp.get_channel().settimeout(60)
            publish(sftp)
    finally:
        transport.close()


if __name__ == '__main__':
    main()
