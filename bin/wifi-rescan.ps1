# Asks Windows to look for networks now and waits for it. `netsh` only prints what was heard
# last, and Windows may not look again for minutes. No administrator needed.
$ErrorActionPreference = 'Stop'
Add-Type -Namespace PhpWifi -Name Wlan -MemberDefinition @'
[DllImport("wlanapi.dll")] public static extern int WlanOpenHandle(uint version, IntPtr reserved, out uint negotiated, out IntPtr handle);
[DllImport("wlanapi.dll")] public static extern int WlanEnumInterfaces(IntPtr handle, IntPtr reserved, out IntPtr list);
[DllImport("wlanapi.dll")] public static extern int WlanScan(IntPtr handle, ref Guid id, IntPtr ssid, IntPtr ie, IntPtr reserved);
'@
$version = [uint32]0
$handle = $list = [IntPtr]::Zero
if ([PhpWifi.Wlan]::WlanOpenHandle(2, [IntPtr]::Zero, [ref]$version, [ref]$handle) -ne 0) { exit 1 }
if ([PhpWifi.Wlan]::WlanEnumInterfaces($handle, [IntPtr]::Zero, [ref]$list) -ne 0) { exit 1 }

# WLAN_INTERFACE_INFO_LIST: the count, an index, then 532 bytes per adapter, its GUID first.
$accepted = 0
$count = [Runtime.InteropServices.Marshal]::ReadInt32($list)
for ($i = 0; $i -lt $count; $i++) {
    $bytes = New-Object byte[] 16
    [Runtime.InteropServices.Marshal]::Copy([IntPtr]::Add($list, 8 + 532 * $i), $bytes, 0, 16)
    $id = New-Object Guid (, $bytes)
    if ([PhpWifi.Wlan]::WlanScan($handle, [ref]$id, [IntPtr]::Zero, [IntPtr]::Zero, [IntPtr]::Zero) -eq 0) { $accepted++ }
}
if ($accepted -eq 0) { exit 1 }

# Windows asks drivers to finish within four seconds.
Start-Sleep -Seconds 4
