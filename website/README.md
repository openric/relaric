# The website www.relaric.com

Plain HTML and CSS, with its fonts (SIL Open Font License) and pictures; nothing to build. Nginx serves the copy in
`/usr/share/nginx/relaric` on the demonstration's server. To publish a change, copy the changed file there:

    sudo install -o root -g root -m 644 website/index.html /usr/share/nginx/relaric/index.html
