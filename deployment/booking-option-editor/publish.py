"""Publish the tested equipment option editor and verified same-signer Android release."""
import base64
import hashlib
import json
import os
from pathlib import Path
import stat
import subprocess
import sys
import tempfile
import urllib.error
import uuid
import zipfile

import paramiko

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(ROOT / 'deployment' / 'offer-editor'))
from publish import apply_transaction, public, put, read
from preflight import PINS

BASE = '6af07b89a214a9431efa13f9aa6d0bfc72a1c5dd'
TESTED = 'f48163697a16048338c8aab2043fdb07647ab458'
OLD_APK_SHA = '8aa9db849c7b8bb0311a497e815b6b1ed4336df6e6e13ae6b7a15645b9a9eec0'
NEW = ('booking_options_admin.php', 'booking_options_form.php')
EDITED = ('booking_options.php', 'ai_knowledge_store.php', 'offer_content.php',
          'rental_offer_details.php', 'mortii_api.php', 'protocol_sync.php', 'admin.php')
PRIVATE = 'rentmor-control-private'


def sha(data):
    return hashlib.sha256(data).hexdigest()


def patch_source(name, old, work):
    path = 'server/' + name
    patch = subprocess.check_output(
        ['git', 'diff', '--no-ext-diff', BASE, TESTED, '--', path], cwd=ROOT)
    if not patch:
        raise RuntimeError('Empty tested patch for ' + name)
    target = work / path
    target.parent.mkdir(exist_ok=True)
    target.write_bytes(old)
    try:
        subprocess.run(['git', 'apply', '--whitespace=nowarn', '-'], input=patch,
                       cwd=work, check=True, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
    except subprocess.CalledProcessError:
        raise RuntimeError('Hosting patch context changed for ' + name + ' SHA256 ' + sha(old)) from None
    return target.read_bytes()


def certify(old, new_path, work):
    tools = sorted(Path(os.environ['ANDROID_HOME']).glob('build-tools/*'))
    apksigner = next(path / 'apksigner' for path in reversed(tools) if (path / 'apksigner').is_file())
    aapt = next(path / 'aapt' for path in reversed(tools) if (path / 'aapt').is_file())

    def signers(path):
        result = subprocess.check_output([apksigner, 'verify', '--print-certs', path], text=True,
                                         stderr=subprocess.DEVNULL)
        return [line for line in result.splitlines() if 'certificate SHA-256 digest:' in line]

    old_path = work / 'old.apk'
    old_path.write_bytes(old)
    current = signers(old_path)
    if not current or current != signers(new_path):
        raise RuntimeError('New APK signature differs from the installed update')
    package = subprocess.check_output([aapt, 'dump', 'badging', new_path],
                                      text=True, stderr=subprocess.DEVNULL).splitlines()[0]
    if not all(token in package for token in ("name='pl.rentmor.protokol'", "versionCode='55'", "versionName='1.7.40'")):
        raise RuntimeError('Unexpected APK package or version')
    with zipfile.ZipFile(new_path) as apk:
        dex = b''.join(apk.read(path) for path in apk.namelist() if path.endswith('.dex'))
    if not all(token in dex for token in (b'BookingOptionsEditor', b'OfferContentEditor', b'NoteHighlights')):
        raise RuntimeError('Missing app features in signed APK')


def verify(sftp, pending, apk):
    for path, _, expected, mode in pending:
        if read(sftp, path) != expected or stat.S_IMODE(sftp.lstat(path).st_mode) != mode:
            raise RuntimeError('Final host readback mismatch for ' + Path(path).name)
    page, _ = public('bruzdownica-stalco/')
    if b'data-rm-booking-options' not in page or b'100 z\xc5\x82/doba za zestaw' not in page:
        raise RuntimeError('Public offer did not render the set price')
    catalogue = json.loads(public('mortii_api.php')[0])
    product = next(p for p in catalogue['products'] if p['name'] == 'Bruzdownica Stalco')
    if not any(o.get('id') == 'odkurzacz' and o.get('set_rate') == 100 for o in product['options']):
        raise RuntimeError('Public form lost the existing set price')
    for path in ('download-app.php?release=55', 'RentMor.apk?release=55'):
        body, headers = public(path)
        if sha(body) != sha(apk):
            raise RuntimeError('Public APK differs')
        if path.startswith('download-app') and ('no-store' not in headers.get('Cache-Control', '')
                or 'RentMor-1.7.40.apk' not in headers.get('Content-Disposition', '')):
            raise RuntimeError('Unexpected public download headers')
    try:
        public('protocol_sync.php')
    except urllib.error.HTTPError as error:
        if error.code != 401:
            raise RuntimeError('Unexpected unauthenticated API status') from None
    else:
        raise RuntimeError('API returned content without an activated device')
    print('EDITOR_PUBLIC_OFFER_OPTIONS_SOURCE_READBACK_AND_APK_VERIFIED')


def publish(sftp):
    info = sftp.lstat(PRIVATE)
    if not stat.S_ISDIR(info.st_mode) or info.st_mode & 0o077:
        raise RuntimeError('Private backup directory is required')
    pending = []
    with tempfile.TemporaryDirectory() as folder:
        work = Path(folder)
        for name in NEW:
            path = 'public_html/' + name
            try:
                sftp.lstat(path)
            except FileNotFoundError:
                pass
            else:
                raise RuntimeError('A new helper already exists on the host: ' + name)
            pending.append((path, None, (ROOT / 'server' / name).read_bytes(), 0o644))
        for name in EDITED:
            path = 'public_html/' + name
            old = read(sftp, path)
            mode = stat.S_IMODE(sftp.lstat(path).st_mode)
            pending.append((path, old, patch_source(name, old, work), mode))
        for path, _, body, _ in pending:
            local = work / Path(path).name
            local.write_bytes(body)
            subprocess.run(['php', '-l', local], check=True, stdout=subprocess.DEVNULL,
                           stderr=subprocess.DEVNULL)

        old = read(sftp, 'public_html/RentMor.apk')
        meta = read(sftp, 'public_html/app-release.json')
        current = json.loads(meta)
        if sha(old) != OLD_APK_SHA or current.get('version') != '1.7.39' or current.get('version_code') != 54:
            raise RuntimeError('Published Android release changed; verify its version first')
        apk_path = ROOT / 'app' / 'build' / 'outputs' / 'apk' / 'release' / 'app-release.apk'
        certify(old, apk_path, work)
        apk = apk_path.read_bytes()
        new_meta = json.dumps({'version':'1.7.40', 'version_code':55,
                               'sha256':sha(apk), 'size':len(apk)}, indent=2).encode() + b'\n'
        pending.extend([('public_html/RentMor.apk', old, apk, 0o644),
                        ('public_html/app-release.json', meta, new_meta, 0o644)])

    backup = PRIVATE + '/booking-option-editor-' + uuid.uuid4().hex
    sftp.mkdir(backup, mode=0o700)
    for path, original, _, _ in pending:
        if original is not None:
            put(sftp, backup + '/' + Path(path).name + '.before', original, 0o600)
    print('EDITOR_PREFLIGHT_PRIVATE_BACKUPS_AND_SAME_SIGNER_VERIFIED')
    apply_transaction(sftp, pending, [], lambda: verify(sftp, pending, apk))
    print('BOOKING_OPTION_EDITOR_PUBLISHED_1.7.40_55_SHA256=' + sha(apk))


def main():
    transport = paramiko.Transport((os.environ['FTP_SERVER'], 22222))
    try:
        transport.start_client(timeout=25)
        key = transport.get_remote_server_key().asbytes()
        pin = base64.b64encode(hashlib.sha256(key).digest()).decode().rstrip('=')
        if pin not in PINS:
            raise RuntimeError('Hosting key pin mismatch')
        transport.auth_password(os.environ['FTP_USERNAME'], os.environ['FTP_PASSWORD'], fallback=False)
        sftp = paramiko.SFTPClient.from_transport(transport)
        sftp.get_channel().settimeout(60)
        publish(sftp)
    finally:
        transport.close()


if __name__ == '__main__':
    try:
        main()
    except RuntimeError as err:
        print('BOOKING_OPTION_EDITOR_DEPLOY_STOPPED: ' + str(err))
        raise SystemExit(1)
    except Exception as err:
        print('BOOKING_OPTION_EDITOR_DEPLOY_STOPPED: ' + type(err).__name__)
        raise SystemExit(1)
