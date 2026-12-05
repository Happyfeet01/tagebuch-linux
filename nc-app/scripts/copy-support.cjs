const fs = require('node:fs')
for (const [dir, name] of [['js', 'support-notice.js'], ['css', 'support-notice.css']]) {
  fs.mkdirSync(dir, { recursive: true })
  fs.copyFileSync('static/' + name, dir + '/' + name)
}
