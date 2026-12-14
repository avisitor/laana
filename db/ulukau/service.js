const express = require('express');
const app = express();

const doc = require('./ulukau-doc.js');
app.use('/doc', doc);

const metadata = require('./ulukau-metadata.js');
app.use('/metadata', metadata);

const PORT = 3000;

module.exports = app;

if (require.main === module) {
  app.listen(PORT, () => {
    console.log(`Streaming Playwright service running on http://localhost:${PORT}`);
  });
}
