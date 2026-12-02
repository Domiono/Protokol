"""Publish the tested legacy T-Racer price cleanup and sync the private project notes."""
import base64
import hashlib
import json
import os
from pathlib import Path
import stat
import subprocess
import sys
import uuid

import paramiko

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(ROOT / 'deployment' / 'offer-editor'))
from publish import apply_transaction, blob, public, put, read
from preflight import PINS

PRIVATE = 'rentmor-control-private'
TARGET = 'public_html/booking_options_admin.php'
EXPECTED = '53be4f948fa3aba61c7488b5faa930d0e3a72c32'
NEXT = '08c46d892cd21fcc8bf2e519b55a0b19750d71d8'
OLD_NOTES = {
    'CONTINUE-RENTMOR.md': 'df4a55ed254e9249732ee8e45f8750868d25668c',
    'RENTMOR-PROJECT-LOG.md': '7fc240fd7878ebb51446a4ae8961f6f345c244b0',
}


def safe_directory(sftp, path):
    mode = sftp.lstat(path).st_mode
    if not stat.S_ISDIR(mode) or stat.S_IMODE(mode) != 0o700:
        raise RuntimeError('Private directory required')


def verify(sftp, change):
    path, _, expected, mode = change
    if read(sftp, path) != expected or stat.S_IMODE(sftp.lstat(path).st_mode) != mode:
        raise RuntimeError('Host readback differs after patch')
    data = json.loads(public('mortii_api.php')[0])
    product = next(p for p in data['products'] if p['name'] == 'Bruzdownica Stalco')
    if not any(o.get('id') == 'odkurzacz' and o.get('set_rate') == 100 for o in product['options']):
        raise RuntimeError('Public set option missing after patch')
    page, _ = public('myjka-cisnieniowa-karcher-hd-7-20-g-classic/')
    if '210 zł/doba za zestaw'.encode() not in page:
        raise RuntimeError('Published washer offer lost the T-Racer price')


def publish(sftp):
    safe_directory(sftp, PRIVATE)
    progress = PRIVATE + '/progress'
    safe_directory(sftp, progress)
    previous = read(sftp, TARGET)
    next_file = ROOT / 'server' / 'booking_options_admin.php'
    new = next_file.read_bytes()
    if blob(previous) != EXPECTED or blob(new) != NEXT:
        raise RuntimeError('Source does not match the reviewed options editor or update')
    subprocess.run(['php', '-l', next_file], check=True)
    change = (TARGET, previous, new, stat.S_IMODE(sftp.lstat(TARGET).st_mode))
    notes = []
    for name, old_sha in OLD_NOTES.items():
        path = progress + '/' + name
        before = read(sftp, path)
        after = (ROOT / 'docs' / name).read_bytes()
        if stat.S_IMODE(sftp.lstat(path).st_mode) != 0o600 or blob(before) != old_sha:
            raise RuntimeError('Private project notes changed; keep the latest copy')
        notes.append((path, before, after, 0o600))
    backup = PRIVATE + '/booking-options-final-' + uuid.uuid4().hex
    sftp.mkdir(backup, mode=0o700)
    for path, before, _, _ in [change, *notes]:
        put(sftp, backup + '/' + Path(path).name + '.before', before, 0o600)
    apply_transaction(sftp, [change], notes, lambda: verify(sftp, change))
    for path, _, body, mode in notes:
        if read(sftp, path) != body or stat.S_IMODE(sftp.lstat(path).st_mode) != mode:
            raise RuntimeError('Private note readback differs')
    print('BOOKING_EDITOR_FIX_AND_TWO_PRIVATE_PROGRESS_FILES_VERIFIED')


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
        sftp.get_channel().settimeout(40)
        publish(sftp)
    finally:
        transport.close()


if __name__ == '__main__':
    try:
        main()
    except RuntimeError as err:
        print('BOOKING_EDITOR_FINAL_STOPPED: ' + str(err))
        raise SystemExit(1)
    except Exception as err:
        print('BOOKING_EDITOR_FINAL_STOPPED: ' + type(err).__name__)
        raise SystemExit(1)
