#!/usr/bin/env python3
"""Local OAuth release hashes and exact preservation of deployed MCP implementation. No deployment."""
import hashlib,json,pathlib,subprocess
root=pathlib.Path(__file__).resolve().parents[1]
manifest=json.loads((root/'release/oauth-stability-manifest.json').read_text())
base=manifest['base_git_commit']
for name,digest in manifest['files'].items():
 if hashlib.sha256((root/name).read_bytes()).hexdigest()!=digest:raise SystemExit('Hash incorrecto: '+name)
protected=['src/CaseQueries.php','src/CameraDrafts.php','src/OfficeDrafts.php','src/RuntimeDefinition.php','src/FileBudget.php','src/SessionBridge.php','public.php','deploy/factory.php','deploy/install.py','release/v6-manifest.json','release/etapa1-manifest.json','tests/expedientes_fixture.sql','assets/office-catalog.json','composer.lock']
for name in protected:
 previous=subprocess.check_output(['git','show',base+':integrations/chatgpt/'+name],cwd=root)
 if previous!=(root/name).read_bytes():raise SystemExit('Archivo protegido alterado: '+name)
previous=subprocess.check_output(['git','show',base+':integrations/chatgpt/src/McpKernel.php'],cwd=root)
marker=b'final class McpKernel\n'
if previous.split(marker,1)[1]!=(root/'src/McpKernel.php').read_bytes().split(marker,1)[1]:raise SystemExit('Implementación MCP alterada')
print(f'Integridad OAuth local: {len(manifest["files"])} hashes, {len(protected)} archivos protegidos y clase McpKernel completa intactos. Sin despliegue.')
