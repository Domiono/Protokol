"""Publish the tested booking form and public calendar, with guarded rollback."""
import base64
import hashlib
import json
import os
from pathlib import Path
import stat
import subprocess
import sys
import tempfile
import urllib.parse
import uuid
from datetime import datetime
from zoneinfo import ZoneInfo

import paramiko

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(ROOT / 'deployment' / 'offer-editor'))
from publish import apply_transaction, public, put, read
from preflight import PINS

BASE = '8ce84844766b8fe18c151f4a5e42e0d65c527a6e'
TESTED = 'ba893ed7fc1f2634e581c60498cc4f4e2fbbf5e1'
NEW_HELPER = 'booking_options.php'
SOURCES = ('ai_knowledge_store.php', 'booking_calendar_rules.php',
           'booking_calendar.php', 'mortii_api.php', 'mortii.js')
HOOKS = ('public_metadata.php', 'category.php',
         'polityka-prywatnosci.php', 'rental_categories.php')
NOTES = ('CONTINUE-RENTMOR.md', 'RENTMOR-PROJECT-LOG.md')
PRIVATE = 'rentmor-control-private'


def point_patch(file, old, work):
    path = 'server/' + file
    patch = subprocess.check_output(
        ['git', 'diff', '--no-ext-diff', BASE, TESTED, '--', path], cwd=ROOT)
    if not patch:
        raise RuntimeError('Empty tested patch for ' + file)
    target = work / path
    target.parent.mkdir(exist_ok=True)
    target.write_bytes(old)
    subprocess.run(['git', 'apply', '--whitespace=nowarn', '-'],
                   input=patch, cwd=work, check=True, stdout=subprocess.DEVNULL,
                   stderr=subprocess.DEVNULL)
    return target.read_bytes()


def lint(name, source, work):
    target = work / name
    target.write_bytes(source)
    parser = ['node', '--check'] if target.suffix == '.js' else ['php', '-l']
    subprocess.run(parser + [str(target)], check=True,
                   stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)


def verify(sftp, expected, changes):
    for path in ('', 'bruzdownica-stalco/', 'sprzet-budowlany/'):
        body, _ = public(path)
        if b'mortii.js?v=9' not in body or b'Fatal error' in body:
            raise RuntimeError('Public version check failed for ' + path)
    if public('mortii.js?v=9')[0] != expected:
        raise RuntimeError('Public JS byte comparison failed')
    data = json.loads(public('mortii_api.php')[0])
    product = next(p for p in data['products'] if p['name'] == 'Bruzdownica Stalco')
    if not any(o.get('id') == 'odkurzacz' and o.get('set_rate') == 100 for o in product['options']):
        raise RuntimeError('Published catalogue does not show the 100 PLN kit')
    month = datetime.now(ZoneInfo('Europe/Warsaw')).strftime('%Y-%m')
    query = urllib.parse.urlencode({'equipment': product['name'], 'month': month,
                                    'rental_days': 1, 'booking_options': '{"odkurzacz":1}'})
    calendar = json.loads(public('booking_calendar.php?' + query)[0])
    if (calendar.get('month') != month or calendar.get('options_checked') is not True
            or not 28 <= len(calendar['days']) <= 31
            or any(set(day) != {'date', 'status', 'slots'} for day in calendar['days'])):
        raise RuntimeError('Public kit availability verification failed')
    for path, _, contents, mode in changes:
        if read(sftp, path) != contents or sftp.lstat(path).st_mode & 0o777 != mode:
            raise RuntimeError('Final host readback mismatch for ' + Path(path).name)
    print('PUBLIC_BOOKING_OPTIONS_GET_AND_SOURCE_READBACK_VERIFIED')


def publish(sftp):
    info = sftp.lstat(PRIVATE)
    if not stat.S_ISDIR(info.st_mode) or info.st_mode & 0o077:
        raise RuntimeError('Private backup directory is required')
    pending = []
    helper = 'public_html/' + NEW_HELPER
    try:
        sftp.lstat(helper)
    except FileNotFoundError:
        pass
    else:
        raise RuntimeError('The new helper already exists on the host')
    with tempfile.TemporaryDirectory() as folder:
        work = Path(folder)
        pending.append((helper, None, (ROOT / 'server' / NEW_HELPER).read_bytes(), 0o644))
        for name in SOURCES:
            path = 'public_html/' + name
            old = read(sftp, path)
            try:
                new = point_patch(name, old, work)
            except subprocess.CalledProcessError:
                raise RuntimeError('Hosting patch context changed for ' + name
                                   + ' SHA256 ' + hashlib.sha256(old).hexdigest()) from None
            pending.append((path, old, new, 0o644))
        for name in HOOKS:
            path = 'public_html/' + name
            old = read(sftp, path)
            if old.count(b'mortii.js?v=8') != 1:
                raise RuntimeError('Unexpected JS cache hook in ' + name)
            pending.append((path, old, old.replace(b'mortii.js?v=8', b'mortii.js?v=9'), 0o644))
        for path, _, source, _ in pending:
            lint(Path(path).name, source, work)

    docs = []
    progress = PRIVATE + '/progress'
    mode = sftp.lstat(progress).st_mode
    if not stat.S_ISDIR(mode) or mode & 0o077:
        raise RuntimeError('Private progress folder is required')
    for name in NOTES:
        target = progress + '/' + name
        old = read(sftp, target)
        proposed = (ROOT / 'docs' / name).read_bytes()
        if sftp.lstat(target).st_mode & 0o777 != 0o600 or old not in proposed:
            print('PROGRESS_COPY_NEEDS_RECONCILIATION')
            docs = []
            break
        docs.append((target, old, proposed, 0o600))

    backup = PRIVATE + '/booking-options-' + uuid.uuid4().hex
    sftp.mkdir(backup, mode=0o700)
    for path, old, _, _ in pending + docs:
        if old is not None:
            put(sftp, backup + '/' + Path(path).name + '.before', old, 0o600)
    print('BOOKING_OPTIONS_PREFLIGHT_AND_PRIVATE_BACKUP_VERIFIED')
    js = next(contents for path, _, contents, _ in pending if path == 'public_html/mortii.js')
    apply_transaction(sftp, pending, docs, lambda: verify(sftp, js, pending))
    if docs:
        for path, _, contents, mode in docs:
            if read(sftp, path) != contents or sftp.lstat(path).st_mode & 0o777 != mode:
                raise RuntimeError('Private note readback mismatch')
        print('TWO_PRIVATE_PROGRESS_DOCUMENTS_VERIFIED')
    print('BOOKING_OPTIONS_PUBLISHED')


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
        sftp.get_channel().settimeout(30)
        publish(sftp)
    finally:
        transport.close()


if __name__ == '__main__':
    try:
        main()
    except RuntimeError as err:
        print('BOOKING_OPTIONS_DEPLOY_STOPPED: ' + str(err))
        raise SystemExit(1)
    except Exception as err:
        print('BOOKING_OPTIONS_DEPLOY_STOPPED: ' + type(err).__name__)
        raise SystemExit(1)
