const https = require('https');
const fs = require('fs');
const path = require('path');

const HTML = `<!DOCTYPE html><html lang="en"><head><script>
var pageImageSizes = { p1: 1, p2: 2 };
var oSeaDObj = {};
function selectSection(id) {
  document.getElementById('ulukaupagetextview').innerText = 'Fixture text for page ' + id;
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
        base: `https://localhost:${port}/ulukau-books/`,
        url: `https://localhost:${port}/ulukau-books/?a=d&d=TESTOID`,
        requests,
        close: () => new Promise(resolve => server.close(resolve))
    };
}

module.exports = { startFixture };
