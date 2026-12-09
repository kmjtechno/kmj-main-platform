#!/usr/bin/env node
// Exact Windows SID ACL checker for P520 private keys and encrypted backup inbox.
// Queries Get-Acl read-only; disallows all foreign/inherited ACL principals.
import { spawnSync } from 'node:child_process';

// Only the inbox Windows PowerShell and its own built-in modules are used.
// PS7 may export an incompatible PSModulePath into the Node process.
export function windowsAclShell(source=process.env) {
  const root=Object.entries(source).find(([k])=>k.toUpperCase()==='SYSTEMROOT')?.[1];
  if(typeof root!=='string'||!/^[A-Za-z]:\\Windows$/i.test(root))return null;
  const home=root+'\\System32\\WindowsPowerShell\\v1.0';
  const env={...source};
  for(const k of Object.keys(env)) {
    if(['PSMODULEPATH','PSHOME','POWERSHELL_DISTRIBUTION_CHANNEL'].includes(k.toUpperCase()))delete env[k];
  }
  env.PSModulePath=home+'\\Modules';
  return {exe:home+'\\powershell.exe',env};
}
export function queryWindowsAcl(script,path){
  const shell=windowsAclShell();
  if(process.platform!=='win32'||!shell)return null;
  const prefix="$ErrorActionPreference='Stop'; $env:PSModulePath=Join-Path $PSHOME 'Modules'; Import-Module (Join-Path $PSHOME 'Modules\\Microsoft.PowerShell.Security\\Microsoft.PowerShell.Security.psd1') -ErrorAction Stop; ";
  const command=Buffer.from(prefix+script,'utf16le').toString('base64');
  const p=spawnSync(shell.exe,['-NoProfile','-NonInteractive','-EncodedCommand',command],
    {encoding:'utf8',timeout:15000,maxBuffer:16384,env:{...shell.env,KMJ_P520_ACL_PATH:path},windowsHide:true});
  if(p.error||p.status!==0||!p.stdout||p.stdout.length>12000)return null;
  try{return JSON.parse(p.stdout.trim());}catch{return null;}
}

const SID=/^S-1-[0-9]+(?:-[0-9]+)+$/;
const SYSTEM='S-1-5-18', ADMINS='S-1-5-32-544';
export function trustedAclReport(report) {
  if (!report || typeof report!=='object' || Array.isArray(report) ||
      report.Protected!==true || !SID.test(report.OwnerSid??'') ||
      report.UserSid!==report.OwnerSid || !Array.isArray(report.Rules) ||
      report.Rules.length<1 || report.Rules.length>12) return false;
  const allowed=new Set([report.UserSid,SYSTEM,ADMINS]);
  let ownerFull=false;
  for(const r of report.Rules){
    if(!r || typeof r!=='object' || !allowed.has(r.Sid) ||
       r.Type!=='Allow' || r.Inherited!==false || r.FullControl!==true) return false;
    if(r.Sid===report.UserSid) ownerFull=true;
  }
  return ownerFull;
}
const SCRIPT=[
  "$ErrorActionPreference='Stop'",
  "$p=$env:KMJ_P520_ACL_PATH",
  "if ([string]::IsNullOrWhiteSpace($p)) { throw 'NO_PATH' }",
  "$item=Get-Item -LiteralPath $p -Force -ErrorAction Stop",
  "if(!$item.PSIsContainer -or ($item.Attributes -band [IO.FileAttributes]::ReparsePoint)){throw 'UNSAFE_DIRECTORY'}",
  "$security=Get-Acl -LiteralPath $p -ErrorAction Stop",
  "$mySid=[Security.Principal.WindowsIdentity]::GetCurrent().User.Value",
  "$ownerSid=$security.GetOwner([Security.Principal.SecurityIdentifier]).Value",
  "$all=@($security.GetAccessRules($true,$true,[Security.Principal.SecurityIdentifier]) | ForEach-Object {",
  "    [PSCustomObject]@{",
  "        Sid=$_.IdentityReference.Value",
  "        Type=$_.AccessControlType.ToString()",
  "        Inherited=[bool]$_.IsInherited",
  "        FullControl=(($_.FileSystemRights -band [Security.AccessControl.FileSystemRights]::FullControl) -eq [Security.AccessControl.FileSystemRights]::FullControl)",
  "    }",
  "})",
  "[PSCustomObject]@{",
  "    Protected=[bool]$security.AreAccessRulesProtected",
  "    OwnerSid=$ownerSid",
  "    UserSid=$mySid",
  "    Rules=$all",
  "} | ConvertTo-Json -Compress -Depth 5"
].join('\n');
export function verifyWindowsPrivateAcl(path){
  if(process.platform!=='win32'||typeof path!=='string'||!path||path.length>1024)return false;
  return trustedAclReport(queryWindowsAcl(SCRIPT,path));
}
