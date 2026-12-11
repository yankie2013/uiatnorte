#!/usr/bin/env python3
"""Rehearse intermediate activation/rollback combinations with synthetic security tests only."""
import pathlib,shutil,subprocess,tempfile
ROOT=pathlib.Path(__file__).resolve().parents[1];BASE='74b1f916f1e53bb7d0a7922066361d7704e1b8d3';PHP='/Applications/MAMP/bin/php/php8.3.30/bin/php'
old={name:subprocess.check_output(['git','show',BASE+':integrations/chatgpt/src/'+name],cwd=ROOT) for name in ['OAuthCore.php','Consent.php','HttpKernel.php','McpKernel.php']}
with tempfile.TemporaryDirectory(prefix='uiat-oauth-transition-') as tmp:
 root=pathlib.Path(tmp)
 for name in ['src','tests','assets']:shutil.copytree(ROOT/name,root/name)
 (root/'vendor').symlink_to(ROOT/'vendor',target_is_directory=True)
 states=[('solo auditoria nueva',['OAuthCore.php','Consent.php','HttpKernel.php']),('auditoria y consentimiento nuevos; core y HTTP antiguos',['OAuthCore.php','HttpKernel.php']),('core nuevo y HTTP antiguo',['HttpKernel.php']),('conjunto nuevo completo',[])]
 for label,older in states:
  for name in old:(root/'src'/name).write_bytes(old[name] if name in older else (ROOT/'src'/name).read_bytes())
  (root/'tests/security.php').write_bytes(subprocess.check_output(['git','show',BASE+':integrations/chatgpt/tests/security.php'],cwd=ROOT) if 'Consent.php' in older else (ROOT/'tests/security.php').read_bytes())
  result=subprocess.run([PHP,str(root/'tests/security.php')],capture_output=True,text=True)
  if result.returncode:raise SystemExit(label+': '+result.stdout+result.stderr)
  print(label+': '+result.stdout.strip(),flush=True)
 print('Las combinaciones inversas de reversión reutilizan los mismos estados compatibles; no se instaló ningún archivo.')
