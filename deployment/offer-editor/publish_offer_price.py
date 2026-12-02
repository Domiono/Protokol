"""One-file RentMor CSS release with private backup and live verification."""
import base64
import hashlib
import os
from pathlib import Path
import re
import stat
import uuid

import paramiko
from preflight import PINS
from publish import public, put, read

ROOT = Path(__file__).resolve().parents[2]
TARGET = "public_html/seo-structure.css"
PRIVATE = "rentmor-control-private"
OLD = "0553f040c18179739bb9a6df7248b65d304dbffb10344df8ba74023183fa30de"
NEW = "4f9a69ef7c9791f13e0c5a4e2faaee82dceddc84b3bfcd2091b4f835a42ba346"
OFFER = "szlifierka-katowa-230mm-bosch-professional-gws-2200/"

def digest(data):
    return hashlib.sha256(data).hexdigest()

def verify(sftp, expected, mode):
    if read(sftp, TARGET) != expected or stat.S_IMODE(sftp.lstat(TARGET).st_mode) != mode:
        raise RuntimeError("Host readback mismatch")
    if public("seo-structure.css")[0] != expected:
        raise RuntimeError("Public CSS readback mismatch")
    html = public(OFFER)[0]
    inline = re.search(rb'<style id="rm-public-accessibility-css">(.*?)</style>', html, re.S)
    if not inline or inline[1].strip() != expected.strip():
        raise RuntimeError("Offer does not inline expected CSS")
    for value in ("40 zł", "Kaucja:", "200 zł", "mortii.js"):
        if value.encode() not in html:
            raise RuntimeError("Unexpected offer markup")
    print("OFFER_PRICE_LIVE_CSS_AND_BOSCH_HTML_VERIFIED")

def deploy(sftp, expected):
    mode = stat.S_IMODE(sftp.lstat(TARGET).st_mode)
    old = read(sftp, TARGET)
    if digest(old) == NEW:
        verify(sftp, expected, mode)
        return
    if digest(old) != OLD:
        raise RuntimeError("Stylesheet SHA256 changed since preflight")
    if mode & 0o7113 or not mode & 0o400:
        raise RuntimeError("Unexpected stylesheet permissions")
    print(f"Preserving existing stylesheet permissions: {mode:04o}")
    private = sftp.lstat(PRIVATE).st_mode
    if not stat.S_ISDIR(private) or private & 0o077:
        raise RuntimeError("No restricted backup directory")
    folder = PRIVATE + "/offer-price-" + uuid.uuid4().hex
    sftp.mkdir(folder, mode=0o700)
    if stat.S_IMODE(sftp.lstat(folder).st_mode) != 0o700:
        raise RuntimeError("Backup folder is not private")
    backup = folder + "/seo-structure.css.before"
    put(sftp, backup, old, 0o600)
    if stat.S_IMODE(sftp.lstat(backup).st_mode) != 0o600:
        raise RuntimeError("Backup file is not private")
    temp = folder + "/replacement.css"
    try:
        put(sftp, temp, expected, mode)
        if read(sftp, TARGET) != old:
            raise RuntimeError("Concurrent source change")
        sftp.posix_rename(temp, TARGET)
        try:
            verify(sftp, expected, mode)
        except Exception:
            if read(sftp, TARGET) != expected:
                raise RuntimeError("Concurrent modification prevents rollback") from None
            put(sftp, temp, read(sftp, backup), mode)
            sftp.posix_rename(temp, TARGET)
            if read(sftp, TARGET) != old:
                raise RuntimeError("Rollback readback mismatch") from None
            print("OFFER_PRICE_ORIGINAL_CSS_RESTORED")
            raise
    finally:
        try:
            sftp.remove(temp)
        except FileNotFoundError:
            pass

def main():
    expected = (ROOT / "server" / "seo-structure.css").read_bytes()
    if digest(expected) != NEW:
        raise RuntimeError("Release content does not match the tested CSS")
    transport = paramiko.Transport((os.environ["FTP_SERVER"], 22222))
    try:
        transport.start_client(timeout=25)
        key = transport.get_remote_server_key().asbytes()
        pin = base64.b64encode(hashlib.sha256(key).digest()).decode().rstrip("=")
        if pin not in PINS:
            raise RuntimeError("Hosting key pin mismatch")
        transport.auth_password(os.environ["FTP_USERNAME"], os.environ["FTP_PASSWORD"], fallback=False)
        sftp = paramiko.SFTPClient.from_transport(transport)
        sftp.get_channel().settimeout(30)
        deploy(sftp, expected)
    finally:
        transport.close()

if __name__ == "__main__":
    try:
        main()
    except RuntimeError as err:
        print("OFFER_PRICE_DEPLOY_STOPPED:", str(err))
        raise SystemExit(1)
    except Exception as err:
        print("OFFER_PRICE_DEPLOY_STOPPED:", type(err).__name__)
        raise SystemExit(1)
