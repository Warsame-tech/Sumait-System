// Read-only manufacturer SDK compatibility probe. No COM registration, device
// disable/enable, all-history fallback, deletion, writes or template API calls.
using System;
using System.IO;
using System.Linq;
using System.Collections.Generic;
using System.Runtime.InteropServices;
using System.Web.Script.Serialization;
using zkemkeeper;

[ComImport, Guid("00000001-0000-0000-C000-000000000046"), InterfaceType(ComInterfaceType.InterfaceIsIUnknown)]
interface IClassFactory
{
    [PreserveSig] int CreateInstance(IntPtr outer, ref Guid iid, [MarshalAs(UnmanagedType.Interface)] out object instance);
    [PreserveSig] int LockServer([MarshalAs(UnmanagedType.Bool)] bool value);
}

class ZktecoMonthlySdkReader
{
    [DllImport("kernel32.dll", CharSet=CharSet.Unicode, SetLastError=true)] static extern IntPtr LoadLibraryEx(string path, IntPtr file, uint flags);
    [DllImport("kernel32.dll", CharSet=CharSet.Ansi)] static extern IntPtr GetProcAddress(IntPtr module, string name);
    [DllImport("kernel32.dll", CharSet=CharSet.Unicode)] static extern bool SetDllDirectory(string path);
    [UnmanagedFunctionPointer(CallingConvention.StdCall)] delegate int GetClassObject(ref Guid clsid, ref Guid iid, out IntPtr factory);
    static JavaScriptSerializer json = new JavaScriptSerializer { MaxJsonLength=20000000 };

    [STAThread]
    static int Main(string[] args)
    {
        IZKEM sdk=null;
        object instance=null;
        bool connected=false;
        string phase="sdk_load";
        try
        {
            if(args.Length!=3)throw new ArgumentException("Expected SDK directory and date range");
            string folder=Path.GetFullPath(args[0]);
            DateTime start=DateTime.ParseExact(args[1],"yyyy-MM-dd HH:mm:ss",System.Globalization.CultureInfo.InvariantCulture);
            DateTime end=DateTime.ParseExact(args[2],"yyyy-MM-dd HH:mm:ss",System.Globalization.CultureInfo.InvariantCulture);
            if(end<start || start.Year!=end.Year || start.Month!=end.Month)throw new ArgumentException("Invalid month bounds");
            string line=File.ReadLines(".env").FirstOrDefault(x=>x.StartsWith("BIOMETRIC_DEVICE_COMM_KEY="));
            int key;
            if(line==null || !Int32.TryParse(line.Substring(line.IndexOf('=')+1).Trim(),out key))throw new InvalidOperationException("Communication key not configured");
            SetDllDirectory(folder);
            IntPtr module=LoadLibraryEx(Path.Combine(folder,"zkemkeeper.dll"),IntPtr.Zero,8);
            if(module==IntPtr.Zero)throw new System.ComponentModel.Win32Exception(Marshal.GetLastWin32Error());
            IntPtr entry=GetProcAddress(module,"DllGetClassObject");
            if(entry==IntPtr.Zero)throw new InvalidOperationException("SDK class factory missing");
            GetClassObject get=(GetClassObject)Marshal.GetDelegateForFunctionPointer(entry,typeof(GetClassObject));
            Guid clsid=new Guid("00853A19-BD51-419B-9269-2DABE57EB61F");
            Guid factoryIid=new Guid("00000001-0000-0000-C000-000000000046");
            IntPtr factoryPointer;
            Marshal.ThrowExceptionForHR(get(ref clsid,ref factoryIid,out factoryPointer));
            IClassFactory factory=(IClassFactory)Marshal.GetObjectForIUnknown(factoryPointer);
            Marshal.Release(factoryPointer);
            Guid sdkIid=typeof(IZKEM).GUID;
            Marshal.ThrowExceptionForHR(factory.CreateInstance(IntPtr.Zero,ref sdkIid,out instance));
            sdk=(IZKEM)instance;
            phase="sdk_connect";
            sdk.SetCommPassword(key);
            connected=sdk.Connect_Net("192.168.88.110",4370);
            if(!connected){int error=0;sdk.GetLastError(ref error);Console.WriteLine(json.Serialize(new{success=false,phase=phase,sdk_error=error,message="Official SDK could not connect. No all-history fallback attempted."}));return 2;}
            phase="verify_serial";
            string serial;
            if(!sdk.GetSerialNumber(1,out serial) || serial!="AEXH223360082")throw new InvalidOperationException("Device serial mismatch");
            phase="ReadTimeGLogData";
            DateTime clockStart=DateTime.UtcNow;
            if(!sdk.ReadTimeGLogData(1,start.ToString("yyyy-MM-dd HH:mm:ss"),end.ToString("yyyy-MM-dd HH:mm:ss")))
            {
                int error=0;sdk.GetLastError(ref error);
                Console.WriteLine(json.Serialize(new{success=false,phase=phase,sdk_error=error,message="Date-range SDK read failed or is unsupported. No full-history read attempted."}));return 3;
            }
            phase="enumerate_month";
            var records=new List<Dictionary<string,string>>();
            string pin;int verify,punch,year,month,day,hour,minute,second,work=0;
            while(sdk.SSR_GetGeneralLogData(1,out pin,out verify,out punch,out year,out month,out day,out hour,out minute,out second,ref work))
            {
                DateTime stamp=new DateTime(year,month,day,hour,minute,second);
                if(stamp<start || stamp>end)throw new InvalidOperationException("SDK returned a record outside requested range; refusing result");
                if(records.Count>=100000)throw new InvalidOperationException("Record safety bound exceeded");
                records.Add(new Dictionary<string,string>{{"device_user_id",pin},{"local_timestamp",stamp.ToString("yyyy-MM-dd HH:mm:ss")},{"state_code",punch.ToString()},{"verification_method",verify.ToString()},{"work_code",work.ToString()}});
            }
            string target=Path.GetFullPath("storage/app/private/biometric-sdk-monthly-download.json");
            Directory.CreateDirectory(Path.GetDirectoryName(target));
            File.WriteAllText(target,json.Serialize(new{device_identity=new{serial_number=serial,status="ZKTECO_SESSION_VERIFIED"},device_count=records.Count,read_method="official_sdk_ReadTimeGLogData",month_start=start.ToString("yyyy-MM-dd HH:mm:ss"),range_end=end.ToString("yyyy-MM-dd HH:mm:ss"),records=records}));
            Console.WriteLine(json.Serialize(new{success=true,read_method="ReadTimeGLogData",serial=serial,records=records.Count,elapsed_seconds=(DateTime.UtcNow-clockStart).TotalSeconds,private_export=target,machine_data_modified=false}));
            return 0;
        }
        catch(Exception error)
        {
            Console.WriteLine(json.Serialize(new{success=false,phase=phase,error_type=error.GetType().Name,hresult=error.HResult,message="SDK probe failed; no records imported and no device write API called."}));return 1;
        }
        finally
        {
            if(connected && sdk!=null){try{sdk.Disconnect();}catch{}}
            if(instance!=null && Marshal.IsComObject(instance))Marshal.FinalReleaseComObject(instance);
        }
    }
}
