"""No network or hospital data: test optional socket-buffer allocation failure."""
import importlib.util
from pathlib import Path
from unittest import TestCase, main
from unittest.mock import patch, MagicMock
import struct
import tempfile

spec = importlib.util.spec_from_file_location('reader', Path(__file__).with_name('zkteco_read_identity.py'))
reader = importlib.util.module_from_spec(spec)
spec.loader.exec_module(reader)


class ReaderStartupTests(TestCase):
    def test_checkpoint_reuses_only_matching_snapshot_and_detects_corruption(self):
        with tempfile.TemporaryDirectory() as folder, patch.object(reader,'ROOT',Path(folder)):
            reader.save_checkpoint(bytearray(b'partial-records'),'SERIAL',5,204,4096)
            data,size=reader.load_checkpoint('SERIAL',5,204)
            self.assertEqual(data,b'partial-records');self.assertEqual(size,4096)
            self.assertEqual(reader.load_checkpoint('SERIAL',6,204)[0],b'')
            self.assertEqual(reader.load_checkpoint('OTHER',5,204)[0],b'')
            path=reader.checkpoint_path();document=reader.json.loads(path.read_text());document['sha256']='invalid'
            path.write_text(reader.json.dumps(document))
            self.assertEqual(reader.load_checkpoint('SERIAL',5,204)[0],b'')

    def test_saved_session_is_private_bounded_and_expires(self):
        with tempfile.TemporaryDirectory() as folder,patch.object(reader,'ROOT',Path(folder)):
            reader.save_checkpoint(bytearray(b'prefix'),'AEXH223360082',1,44,1024,{'session':17,'reply':2,'local_port':54321})
            self.assertEqual(reader.saved_connection()['local_port'],54321)
            document=reader.json.loads(reader.checkpoint_path().read_text())
            document['connection']['saved_at']-=181
            reader.checkpoint_path().write_text(reader.json.dumps(document))
            self.assertIsNone(reader.saved_connection())

    def test_complete_read_resumes_after_rechecking_saved_head_and_boundary(self):
        def packet(code,data=b''):
            return struct.pack('<4H',code,0,17,1)+data
        sizes=bytearray(80);struct.pack_into('<i',sizes,32,1)
        timestamp=((((26*12+10)*31+7)*24+9)*60)*60
        record=struct.pack('<H24sBIB8s',1,b'007',1,timestamp,0,b'')
        payload=struct.pack('<I',40)+record
        responses=[packet(2000),packet(2000,b'~SerialNumber=AEXH223360082\0'),packet(2000,b'PRO FACE 200\0'),packet(2000,b'Fixture\0'),packet(2000,sizes),packet(2000,b'\0'+struct.pack('<I',44)),packet(1501,payload[:20]),packet(1501,payload[:20]),packet(1500,struct.pack('<I',24)),packet(1501,payload[20:]),packet(2000),TimeoutError(),packet(2000,sizes),packet(2000)]
        sock=MagicMock();sock.recv.side_effect=responses
        with tempfile.TemporaryDirectory() as folder,patch.object(reader,'ROOT',Path(folder)),patch.object(reader.socket,'socket',return_value=sock),patch.object(reader.sys,'argv',['reader','--attendance','--month-start','2026-11-01 00:00:00','--month-end','2026-12-01 00:00:00']):
            reader.save_checkpoint(bytearray(payload[:20]),'AEXH223360082',1,44,4096)
            result=reader.probe(False)
        self.assertEqual(result.get('attendance_read'),1,result)
        self.assertEqual(result['resumed_bytes'],20)
        offsets=[struct.unpack_from('<ii',c.args[0],8) for c in sock.send.call_args_list if struct.unpack_from('<H',c.args[0])[0]==1504]
        self.assertEqual(offsets,[(0,20),(0,20),(20,24)])

    def test_complete_chunked_month_read_uses_no_write_commands(self):
        def packet(code, data=b''):
            return struct.pack('<4H',code,0,99 if code in (1500,1501) else 17,1)+data
        sizes=bytearray(80);struct.pack_into('<i',sizes,32,1)
        # Device packed time: 8 November 2026 at 09:00 local.
        timestamp=((((26*12+10)*31+7)*24+9)*60)*60
        record=struct.pack('<H24sBIB8s',1,b'007',1,timestamp,0,b'')
        payload=struct.pack('<I',40)+record
        responses=[packet(2000),packet(2000,b'~SerialNumber=AEXH223360082\0'),packet(2000,b'PRO FACE 200\0'),packet(2000,b'Fixture\0'),packet(2000,sizes),packet(2000,b'\0'+struct.pack('<I',len(payload))),packet(1500,struct.pack('<I',len(payload))),packet(1501,payload),packet(2000),TimeoutError(),packet(2000,sizes),packet(2000)]
        sock=MagicMock();sock.recv.side_effect=responses
        with tempfile.TemporaryDirectory() as folder, patch.object(reader,'ROOT',Path(folder)), patch.object(reader.socket,'socket',return_value=sock),patch.object(reader.sys,'argv',['reader','--attendance','--month-start','2026-11-01 00:00:00','--month-end','2026-12-01 00:00:00']):
            result=reader.probe(False)
            self.assertEqual(result.get('attendance_read'),1,result)
            exported=reader.json.loads((Path(folder)/'storage/app/private/biometric-attendance-download.json').read_text())
            self.assertEqual(exported['records'][0]['device_user_id'],'007')
        commands=[struct.unpack_from('<H',call.args[0])[0] for call in sock.send.call_args_list]
        self.assertIn(1503,commands);self.assertIn(1504,commands)
        self.assertTrue(set(commands)<= {1000,1001,11,1100,50,1503,1504})
        for call in sock.send.call_args_list[1:]:
            self.assertEqual(struct.unpack_from('<H',call.args[0],4)[0],17)

    def test_rejected_receive_buffer_does_not_crash_reader(self):
        sock = MagicMock()
        sock.setsockopt.side_effect = OSError(10055, 'Synthetic allocation failure')
        sock.connect.side_effect = TimeoutError('Synthetic timeout')
        with patch.object(reader.socket, 'socket', return_value=sock):
            result = reader.probe(False)
        self.assertEqual(result['read_phase'], 'session_handshake')
        self.assertEqual(result['status'], 'NO_VERIFIED_PROTOCOL_RESPONSE')
        self.assertEqual(sock.setsockopt.call_count, 3)
        sock.close.assert_called_once()


if __name__ == '__main__':
    main()
