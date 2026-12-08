const { Client } = require('basic-ftp');
const fs = require('fs');
const path = require('path');
(async () => {
  const pass = fs.readFileSync('.ftp-pass','utf8').trim();
  const c = new Client(30000); c.ftp.verbose = false;
  await c.access({host: process.env.FTP_HOST || 'consexvip.cl', user: process.env.FTP_USER || 'consexvip', password: pass, secure:false});
  const remote = '/domains/consexvip.cl/public_html/api/admin/_tmp_sticky_diag.php';
  try { const r = await c.sendCommand('DELE', remote); console.log('DELE', remote, JSON.stringify(r)); } catch(e) { console.error('DELE error', remote, e.message); }
  c.close();
})().catch(e => { console.error(e); process.exit(1); });
