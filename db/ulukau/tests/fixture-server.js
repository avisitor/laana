const https = require('https');
const fs = require('fs');
const path = require('path');

const HTML = `<!DOCTYPE html><html lang="en"><head><script>
var pageImageSizes = { p1: 1, p2: 2, p3: 3 };
var oSeaDObj = {};
function selectSection(id) {
  // p3 deliberately repeats p2's text so a dropped previousText argument
  // takes the fast path instead of timing out.
  var text = id === 'p3' ? 'Fixture text for page p2' : 'Fixture text for page ' + id;
  document.getElementById('ulukaupagetextview').innerText = text;
}
</script></head><body><div id="ulukaupagetextview"></div></body></html>`;

async function startFixture() {
    const requests = [];
    const server = https.createServer({
        key: fs.readFileSync(path.join(__dirname, 'key.pem')),
        cert: fs.readFileSync(path.join(__dirname, 'cert.pem'))
    }, (req, res) => {
        requests.push({ url: req.url, headers: req.headers });
        if (req.url.startsWith('/ulukau-books/')) {
            res.writeHead(200, { 'Content-Type': 'text/html; charset=utf-8' });
            res.end(HTML);
        } else {
            res.writeHead(404);
            res.end('not found');
        }
    });
    await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));
    const port = server.address().port;
    return {
        base: `https://127.0.0.1:${port}/ulukau-books/`,
        url: `https://127.0.0.1:${port}/ulukau-books/?a=d&d=TESTOID`,
        requests,
        close: () => new Promise(resolve => server.close(resolve))
    };
}

module.exports = { startFixture };
