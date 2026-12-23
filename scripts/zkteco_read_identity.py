"""Bounded read-only ZKTeco session/identity probe; never downloads templates or writes options.

Protocol framing and command constants cross-checked against fananimi/pyzk zk/base.py
and zk/const.py. Allowlisted session/authentication, identity, count, user-directory
and attendance read commands only.
Read-mode buffered attendance framing cross-checked with the upstream pyzk
implementation and adrobinoga/zk-protocol command table. No buffer writes,
device disable/enable, reset, log deletion or user writes.
"""
import json
import socket
import struct
from pathlib import Path
import os
import sys
import time
import base64
import hashlib
from datetime import datetime

HOST, PORT = "192.168.88.110", 4370
ROOT = Path(__file__).resolve().parent.parent
ALLOWED = {1000, 1001, 11, 1100, 1102, 50, 9, 13, 1503, 1504}


def checkpoint_path():
    return ROOT / 'storage/app/private/biometric-attendance-checkpoint.json'


def save_checkpoint(data, serial, count, expected, chunk_size, connection=None):
    path = checkpoint_path()
    path.parent.mkdir(parents=True, exist_ok=True)
    document = {'serial': serial, 'count': count, 'expected': expected, 'chunk_size': chunk_size,
                'sha256': hashlib.sha256(data).hexdigest(), 'data': base64.b64encode(data).decode('ascii')}
    if connection:
        document['connection']={**connection,'saved_at':time.time()}
    temporary = path.with_suffix('.tmp')
    temporary.write_text(json.dumps(document), encoding='utf-8')
    temporary.replace(path)


def load_checkpoint(serial, count, expected):
    try:
        document = json.loads(checkpoint_path().read_text(encoding='utf-8'))
        if (document['serial'], document['count'], document['expected']) != (serial, count, expected):
            return bytearray(), 8192
        data = bytearray(base64.b64decode(document['data'], validate=True))
        if len(data)>expected or hashlib.sha256(data).hexdigest()!=document['sha256']:
            return bytearray(), 8192
        return data, max(1024,min(8192,int(document.get('chunk_size',8192))))
    except (OSError,ValueError,KeyError,TypeError):
        return bytearray(), 8192


def configured_key():
    value = os.environ.get('BIOMETRIC_DEVICE_COMM_KEY')
    if value is None:
        for line in (ROOT / '.env').read_text(encoding='utf-8-sig').splitlines():
            if line.startswith('BIOMETRIC_DEVICE_COMM_KEY='):
                value = line.split('=', 1)[1].strip()
                break
    return int(value) if value is not None and value.isdecimal() else None


def commkey(key, session):
    result = 0
    for bit in range(32):
        result = (result << 1) | ((key >> bit) & 1)
    result = (result + session) & 0xffffffff
    values = [b ^ c for b, c in zip(struct.pack('<I', result), b'ZKSO')]
    values = values[2:] + values[:2]
    return bytes([values[0] ^ 50, values[1] ^ 50, 50, values[3] ^ 50])


def checksum(packet):
    total = 0
    for offset in range(0, len(packet) - 1, 2):
        total += struct.unpack_from("<H", packet, offset)[0]
        if total > 65535:
            total -= 65535
    if len(packet) % 2:
        total += packet[-1]
    while total > 65535:
        total -= 65535
    total = ~total
    while total < 0:
        total += 65535
    return total


def saved_connection():
    try:
        document=json.loads(checkpoint_path().read_text(encoding='utf-8'))
        connection=document.get('connection',{})
        if document['serial']!='AEXH223360082' or not 0<=time.time()-connection['saved_at']<180:
            return None
        if not all(isinstance(connection.get(k),int) for k in ('session','reply','local_port')) or not 1<=connection['local_port']<=65535:
            return None
        return connection
    except (OSError,ValueError,KeyError,TypeError):
        return None


def exact(sock, count):
    data = b""
    while len(data) < count:
        chunk = sock.recv(count - len(data))
        if not chunk:
            raise ValueError("Peer closed without a complete ZKTeco frame")
        data += chunk
    return data


def probe(tcp):
    sock = socket.socket(socket.AF_INET, socket.SOCK_STREAM if tcp else socket.SOCK_DGRAM)
    if not tcp:
        # A historical export arrives as a rapid UDP burst (~2.2 MB on this machine).
        # The default Windows socket buffer can drop records before Python drains it.
        # Some Windows accounts reject large allocations with WSAENOBUFS (10055).
        # Buffer tuning is optional; do not abort startup because a size is rejected.
        for buffer_size in (8 * 1024 * 1024, 1024 * 1024, 256 * 1024):
            try:
                sock.setsockopt(socket.SOL_SOCKET, socket.SO_RCVBUF, buffer_size)
                break
            except OSError:
                continue
    sock.settimeout(3)
    session, reply = 0, 65534
    connected = False
    keep_session = False
    reused_session = False

    def command(code, payload=b""):
        nonlocal session, reply
        if code not in ALLOWED:
            raise ValueError("Command not in read-only allowlist")
        if code == 9 and payload != b'\x05':
            raise ValueError('Only the user-directory selector is permitted; template reads are blocked')
        if code == 1503 and payload != struct.pack('<bhii',1,13,0,0):
            raise ValueError('Only read-mode attendance buffer initialization is permitted')
        if code == 1504 and (len(payload)!=8 or not 0 <= struct.unpack('<ii',payload)[0] < 20000004 or not 1 <= struct.unpack('<ii',payload)[1] <= 8192):
            raise ValueError('Invalid attendance read offset/length')
        original = struct.pack("<4H", code, 0, session, reply) + payload
        reply = (reply + 1) % 65535
        frame = struct.pack("<4H", code, checksum(original), session, reply) + payload
        if tcp:
            sock.sendall(struct.pack("<HHI", 0x5050, 0x7282, len(frame)) + frame)
            a, b, length = struct.unpack("<HHI", exact(sock, 8))
            if (a, b) != (0x5050, 0x7282) or not 8 <= length <= 4096:
                raise ValueError("Peer response is not a supported ZKTeco TCP frame")
            response = exact(sock, length)
        else:
            response = None
            for request_attempt in range(1 if code in (1102,1504) else 2):
                sock.send(frame)
                try:
                    response = sock.recv(4096)
                    break
                except socket.timeout:
                    if request_attempt == (0 if code in (1102,1504) else 1):
                        raise
            if len(response) < 8:
                raise ValueError("Incomplete ZKTeco UDP response")
        status, _, response_session, reply = struct.unpack("<4H", response[:8])
        # The authenticated session is established by CONNECT only. Stream/buffer
        # replies on this firmware may carry another header value; never replace
        # our session with it (the upstream SDK keeps the CONNECT session too).
        if code == 1000:
            session = response_session
        return status, response[8:]

    result = {"transport": "TCP" if tcp else "UDP", "address": HOST, "port": PORT, "read_phase": "session_handshake"}
    try:
        connection=saved_connection() if '--attendance' in sys.argv else None
        if connection:
            try:
                sock.bind(('0.0.0.0',connection['local_port']))
            except OSError:
                connection=None
        sock.connect((HOST, PORT))
        code=0
        if connection:
            session,reply=connection['session'],connection['reply']
            # Do not issue unrelated option/count commands while a prepared dataset
            # is retained. Validate the authenticated session through its read anchors.
            reused_session=True
            code=2000
        if not reused_session:
            session,reply=0,65534
            code, _ = command(1000)
        if code == 2005:
            result['read_phase'] = 'authentication'
            key = configured_key()
            if key is None:
                return {**result, "status": "AUTHENTICATION_REQUIRED", "message": "A configured device communication key is required. No guessing attempted."}
            code, _ = command(1102, commkey(key, session))
            if code != 2000:
                return {**result, "status": "AUTHENTICATION_REJECTED", "message": "Configured communication key was rejected. No additional keys attempted."}
        if code != 2000:
            return {**result, "status": "UNSUPPORTED_RESPONSE", "response_code": code}
        connected = True
        result['read_phase'] = 'read_identity'
        result["status"] = "ZKTECO_SESSION_VERIFIED"
        if reused_session:
            result.update({'serial_number':'AEXH223360082','model':connection.get('model','PRO FACE 200'),'firmware':connection.get('firmware','Ver 6.60 May 14 2018')})
        for label, code, query in ([] if reused_session else [("serial_number", 11, b"~SerialNumber\0"), ("model", 11, b"~DeviceName\0"), ("firmware", 1100, b"")]):
            status, data = command(code, query)
            if status == 2000:
                value = data.split(b"\0", 1)[0].decode("utf-8", errors="replace")
                result[label] = value.split("=", 1)[-1][:100]
        if '--attendance' in sys.argv:
            month_start = datetime.fromisoformat(sys.argv[sys.argv.index('--month-start') + 1]) if '--month-start' in sys.argv else datetime.now().replace(day=1,hour=0,minute=0,second=0,microsecond=0)
            month_end = datetime.fromisoformat(sys.argv[sys.argv.index('--month-end') + 1]) if '--month-end' in sys.argv else datetime(month_start.year+int(month_start.month==12),month_start.month%12+1,1)
            if month_start.day != 1 or month_end <= month_start:
                raise ValueError('Invalid month bounds')
            result['read_phase'] = 'attendance_count'
            if tcp:
                raise ValueError('Historical reader requires verified UDP transport')
            if result.get('serial_number') != 'AEXH223360082':
                raise ValueError('Device serial mismatch; refusing attendance retrieval')
            if reused_session:
                saved=json.loads(checkpoint_path().read_text(encoding='utf-8'))
                status,sizes=2000,bytearray(80)
                struct.pack_into('<i',sizes,32,saved['count'])
            else:
                status, sizes = command(50)
            if status != 2000 or len(sizes) < 80:
                raise ValueError('Cannot verify attendance count')
            count = struct.unpack_from('<i', sizes, 32)[0]
            result['device_record_count'] = count
            if not 0 <= count <= 500000:
                raise ValueError('Attendance count exceeds bounded reader')
            records = []
            record_size = 0
            if count:
                result['read_phase'] = 'prepare_attendance_buffer'
                sock.settimeout(5)
                # Read-mode selector 1, dataset ATTLOG (13), no write data.
                if reused_session:
                    saved=json.loads(checkpoint_path().read_text(encoding='utf-8'))
                    if saved['count']!=count:
                        reused_session=False
                    else:
                        status,info=2000,b'\0'+struct.pack('<I',saved['expected'])
                if not reused_session:
                    status, info = command(1503, struct.pack('<bhii', 1, 13, 0, 0))
                if status != 2000 or len(info) < 5:
                    raise ValueError('Device does not support bounded attendance buffer reads')
                expected = struct.unpack_from('<I', info, 1)[0]
                result['expected_bytes'] = expected
                if not 4 <= expected <= 20000004:
                    raise ValueError('Attendance transfer outside size limit')
                sock.settimeout(3)
                data, chunk_size = load_checkpoint(result['serial_number'],count,expected)
                deadline = time.monotonic() + 35
                last_renewal = 0
                renewals = 0

                def persist():
                    address=sock.getsockname()
                    connection={'session':session,'reply':reply,'local_port':address[1],'model':result.get('model'),'firmware':result.get('firmware')} if isinstance(address,tuple) and isinstance(address[1],int) else None
                    save_checkpoint(data,result['serial_number'],count,expected,chunk_size,connection)

                def read_anchor_once(offset, amount):
                    code, payload=command(1504,struct.pack('<ii',offset,amount))
                    if code==1501 and len(payload)==amount:
                        return payload
                    if code!=1500 or len(payload)<4 or struct.unpack_from('<I',payload)[0]!=amount:
                        raise ValueError('Cannot verify saved attendance snapshot')
                    anchor=bytearray()
                    while True:
                        packet=sock.recv(65535)
                        if len(packet)<8:
                            raise ValueError('Short snapshot verification frame')
                        code=struct.unpack_from('<H',packet)[0]
                        if code==2000:
                            break
                        if code!=1501 or len(anchor)+len(packet)-8>amount:
                            raise ValueError('Invalid snapshot verification frame')
                        anchor.extend(packet[8:])
                    if len(anchor)!=amount:
                        raise ValueError('Incomplete snapshot verification')
                    return anchor

                def read_anchor(offset, amount):
                    for attempt in range(3):
                        try:
                            return read_anchor_once(offset,amount)
                        except (OSError,ValueError):
                            sock.settimeout(.15)
                            try:
                                while True: sock.recv(65535)
                            except OSError:
                                pass
                            finally:
                                sock.settimeout(3)
                    raise ValueError('Saved snapshot verification failed after 3 attempts; checkpoint retained, no partial import')

                if data:
                    # Count/size/serial plus head and saved-boundary checks guard resume.
                    # No source snapshot hash is supplied by this legacy protocol.
                    anchor_size=min(1024,len(data))
                    head_matches=read_anchor(0,anchor_size)==data[:anchor_size]
                    boundary_matches=read_anchor(len(data)-anchor_size,anchor_size)==data[-anchor_size:]
                    result['checkpoint_head_matches']=head_matches
                    result['checkpoint_boundary_matches']=boundary_matches
                    if not head_matches or not boundary_matches:
                        data=bytearray();chunk_size=8192
                last_renewal=len(data)
                result['resumed_bytes']=len(data)
                result['reused_session']=reused_session

                def renew_attendance_session():
                    nonlocal connected
                    # Re-authenticate without disabling the device or touching stored data.
                    connect_code, _ = command(1000)
                    if connect_code == 2005:
                        key = configured_key()
                        if key is None:
                            raise ValueError('Communication key missing during session renewal')
                        connect_code, _ = command(1102, commkey(key, session))
                    if connect_code != 2000:
                        raise ValueError('Device rejected session renewal')
                    connected = True
                    size_code, renewed_sizes = command(50)
                    if size_code != 2000 or len(renewed_sizes)<80 or struct.unpack_from('<i',renewed_sizes,32)[0] != count:
                        raise ValueError('Attendance count changed during session renewal; refusing mixed snapshot')
                    buffer_code, renewed_info = command(1503,struct.pack('<bhii',1,13,0,0))
                    if buffer_code != 2000 or len(renewed_info)<5 or struct.unpack_from('<I',renewed_info,1)[0] != expected:
                        raise ValueError('Attendance snapshot size changed during session renewal')
                    if data:
                        size=min(1024,len(data))
                        if read_anchor(0,size)!=data[:size] or read_anchor(len(data)-size,size)!=data[-size:]:
                            raise ValueError('Attendance snapshot contents changed during renewal; refusing mixed data')

                while len(data) < expected:
                    result['read_phase'] = 'receiving_chunk'
                    result['received_bytes'] = len(data)
                    if time.monotonic() > deadline:
                        persist()
                        keep_session=True
                        return {**result,'status':'DOWNLOAD_PENDING','message':'Progress saved. Continue to resume this verified snapshot; no partial records imported.'}
                    amount = min(chunk_size, expected-len(data))
                    block = None
                    chunk_error = 'No response'
                    for attempt in range(3):
                        try:
                            code, payload = command(1504, struct.pack('<ii',len(data),amount))
                            chunk = bytearray()
                            if code == 1501:
                                chunk.extend(payload)
                            elif code != 1500:
                                raise ValueError('Unexpected chunk response code '+str(code))
                            if code == 1500:
                                if len(payload)<4 or struct.unpack_from('<I',payload)[0] != amount:
                                    raise ValueError('Chunk length mismatch')
                                while True:
                                    packet=sock.recv(65535)
                                    if len(packet)<8:
                                        raise ValueError('Short chunk packet')
                                    packet_code=struct.unpack_from('<H',packet)[0]
                                    if packet_code==2000:
                                        break
                                    if packet_code!=1501:
                                        raise ValueError('Unexpected chunk packet')
                                    chunk.extend(packet[8:])
                                    if len(chunk)>amount:
                                        raise ValueError('Chunk exceeds requested size')
                            if len(chunk)!=amount:
                                raise ValueError('Incomplete chunk')
                            block=chunk
                            break
                        except (OSError,ValueError) as error:
                            chunk_error = str(error)
                            # Drain remaining frames before retrying exactly the same offset.
                            sock.settimeout(.15)
                            try:
                                while True: sock.recv(65535)
                            except OSError:
                                pass
                            finally:
                                sock.settimeout(3)
                    if block is None:
                        if chunk_size > 1024:
                            chunk_size = max(1024, chunk_size // 2)
                            continue
                        if renewals < 4:
                            renew_attendance_session()
                            renewals += 1
                            last_renewal=len(data)
                            continue
                        persist()
                        raise ValueError('Attendance chunk failed after 3 bounded attempts: '+chunk_error)
                    data.extend(block)
                    if len(data) % 65536 == 0 or len(data) == expected:
                        persist()
                        progress_path=ROOT / 'storage/app/private/biometric-read-progress.json'
                        progress_path.parent.mkdir(parents=True,exist_ok=True)
                        progress_path.write_text(json.dumps({'phase':'receiving_chunk','received_bytes':len(data),'expected_bytes':expected,'chunk_bytes':chunk_size}),encoding='utf-8')
                result['received_bytes']=len(data)
                total = struct.unpack_from('<I', data)[0]
                if total != len(data) - 4 or total % count:
                    raise ValueError('Attendance count and payload disagree; retry when idle')
                record_size = total // count
                if record_size not in (16, 40):
                    raise ValueError(f'Unsupported attendance record size: {record_size}')
                for offset in range(4, len(data), record_size):
                    r = data[offset:offset + record_size]
                    if record_size == 40:
                        pin = bytes(r[2:26]).split(b'\0',1)[0].decode('ascii')
                        verify, packed, punch = r[26], struct.unpack_from('<I',r,27)[0], r[31]
                        work = ''
                    else:
                        pin = str(struct.unpack_from('<I',r)[0])
                        packed = struct.unpack_from('<I',r,4)[0]
                        verify, punch = r[8], r[9]
                        work = str(struct.unpack_from('<I',r,12)[0])
                    seconds = packed % 60; packed //= 60
                    minutes = packed % 60; packed //= 60
                    hours = packed % 24; packed //= 24
                    day = packed % 31 + 1; packed //= 31
                    month = packed % 12 + 1; year = packed // 12 + 2000
                    stamp = datetime(year,month,day,hours,minutes,seconds).strftime('%Y-%m-%d %H:%M:%S')
                    if not pin or len(pin)>32 or not all(c.isalnum() or c in '_-' for c in pin):
                        raise ValueError('Unsupported attendance User ID')
                    if month_start <= datetime.fromisoformat(stamp) < month_end:
                        records.append({'device_user_id':pin,'local_timestamp':stamp,'state_code':str(punch),'verification_method':str(verify),'work_code':work})
                del data
                # Verify the device's records remain present; concurrent punches may increase count.
                for _ in range(4):
                    try:
                        trailing = sock.recv(4096)
                        if len(trailing)>=8 and struct.unpack_from('<H',trailing)[0]==2000:
                            break
                    except socket.timeout:
                        break
                status, after_sizes = command(50)
                if status != 2000 or len(after_sizes)<80:
                    raise ValueError('Cannot verify device record count after read')
                result['device_records_after'] = struct.unpack_from('<i',after_sizes,32)[0]
                if result['device_records_after'] < count:
                    raise ValueError('Device count decreased during read; manual investigation needed')
            target = ROOT / 'storage/app/private/biometric-attendance-download.json'
            target.parent.mkdir(parents=True,exist_ok=True)
            # Full transport must validate before the filtered month can be imported.
            target.write_text(json.dumps({'device_identity':result,'record_size':record_size,'device_count':len(records),'source_device_count':count,'month_start':month_start.strftime('%Y-%m-%d %H:%M:%S'),'month_end':month_end.strftime('%Y-%m-%d %H:%M:%S'),'records':records}),encoding='utf-8')
            result['attendance_read'] = len(records)
            result['record_size'] = record_size
            result['sanitized_staging_file'] = str(target)
        if '--users' in sys.argv:
            if tcp:
                raise ValueError('User directory reader is restricted to the verified UDP variant')
            status, sizes = command(50)
            if status != 2000 or len(sizes) < 80:
                raise ValueError('Could not verify user count before directory read')
            count = struct.unpack_from('<i', sizes, 16)[0]
            if not 0 <= count <= 20000:
                raise ValueError('User count outside supported bounds')
            users = []
            if count:
                status, info = command(9, b'\x05')
                if status != 1500 or len(info) < 4:
                    raise ValueError('Device did not accept documented user-directory transfer')
                expected = struct.unpack_from('<I', info)[0]
                if not 4 <= expected <= 20000 * 120 + 4:
                    raise ValueError('Directory transfer length outside bounds')
                directory = bytearray()
                deadline = time.monotonic() + 20
                while len(directory) < expected:
                    if time.monotonic() > deadline:
                        raise ValueError('Directory transfer exceeded time limit')
                    packet = sock.recv(65535)
                    if len(packet) < 8:
                        raise ValueError('Short directory datagram')
                    packet_code, _, packet_session, _ = struct.unpack('<4H', packet[:8])
                    # This firmware's streamed data headers use a separate session value.
                    # The connected UDP socket pins the source; command, declared size,
                    # complete record layout and reported user count are independently checked.
                    if packet_code != 1501:
                        raise ValueError(f'Unexpected directory response type: {packet_code}')
                    directory.extend(packet[8:])
                    if len(directory) > expected:
                        raise ValueError('Directory exceeds declared size')
                if len(directory) != count * 72 + 4 or struct.unpack_from('<I', directory)[0] != count * 72:
                    raise ValueError('Directory is not the verified 72-byte record layout')
                for offset in range(4, len(directory), 72):
                    # Select only name and public User ID. Never decode/store password/card/template fields.
                    record = directory[offset:offset + 72]
                    name = bytes(record[11:35]).split(b'\0', 1)[0].decode('utf-8', errors='strict').strip()
                    user_id = bytes(record[48:72]).split(b'\0', 1)[0].decode('ascii', errors='strict')
                    if not user_id or len(user_id) > 32 or not all(c.isalnum() or c in '_-' for c in user_id):
                        raise ValueError('Directory contains unsupported User ID')
                    users.append({'device_user_id': user_id, 'name': name})
                for index in range(len(directory)):
                    directory[index] = 0
                del directory
            if len({user['device_user_id'] for user in users}) != count:
                raise ValueError('Duplicate User IDs in directory; refusing ambiguous import')
            target = ROOT / 'storage/app/private/biometric-device-users.json'
            target.parent.mkdir(parents=True, exist_ok=True)
            target.write_text(json.dumps({'device_identity': result, 'users': users}, ensure_ascii=False), encoding='utf-8')
            result['users_read'] = len(users)
            result['sanitized_staging_file'] = str(target)
        return result
    except (OSError, ValueError, UnicodeError) as error:
        return {**result, "status": "NO_VERIFIED_PROTOCOL_RESPONSE", "message": str(error)}
    finally:
        if connected and not keep_session:
            try:
                command(1001)
            except (OSError, ValueError):
                pass
        sock.close()


if __name__ == "__main__":
    try:
        if '--self-test' in sys.argv:
            # Startup/file-access check only. Does not open a device socket or reveal the key.
            key_present = configured_key() is not None
            folder = ROOT / 'storage/app/private'
            folder.mkdir(parents=True, exist_ok=True)
            import tempfile
            with tempfile.TemporaryFile(dir=folder) as test_file:
                test_file.write(b'check')
            with socket.socket(socket.AF_INET, socket.SOCK_DGRAM):
                pass
            print(json.dumps({'reader_ready': True, 'key_configured': key_present, 'socket_provider_ready': True}))
        else:
            tcp_result = probe(False) if '--attendance' in sys.argv else probe(True)
            results = [tcp_result]
            if '--attendance' not in sys.argv and tcp_result["status"] == "NO_VERIFIED_PROTOCOL_RESPONSE":
                results.append(probe(False))
            print(json.dumps({"checks": results, "users_read": sum(r.get('users_read', 0) for r in results), "attendance_read": sum(r.get('attendance_read',0) for r in results), "machine_data_modified": False}, indent=2))
    except Exception as error:
        # No traceback, raw payloads or exception values (which may contain sensitive paths).
        code = getattr(error, 'winerror', None) or getattr(error, 'errno', None)
        detail = (' OS error code ' + str(code)) if code is not None else ''
        message = 'Windows socket provider could not initialize (10106). Check the reader process SystemRoot/WINDIR environment and Windows networking provider. This is not an HR or employee permission error.' if code == 10106 else type(error).__name__ + detail + ': local reader failed; check executable, environment and private-storage permissions.'
        print(json.dumps({'checks': [{'status': 'READER_FAILURE', 'read_phase': 'reader_runtime', 'message': message}], 'machine_data_modified': False}))
        sys.exit(1)

