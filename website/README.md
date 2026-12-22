# The website www.relaric.com

Plain HTML and CSS, with its fonts (SIL Open Font License) and pictures; nothing to build. Nginx serves the copy in
`/usr/share/nginx/relaric` on the demonstration's server. To publish a change, copy the changed file there:

    sudo install -o root -g root -m 644 website/index.html /usr/share/nginx/relaric/index.html

A file in a folder the live copy does not have yet needs the folder first, for example
`sudo install -d -o root -g root -m 755 /usr/share/nginx/relaric/js`.

The graph on the front page moves (`js/living-graph.js`): light runs along each relation of the picture from its
subject to its object. The positions in the script follow `img/graph-choral-society.webp`; change both together.
It is still where the reader's system asks for less motion, and Pause stops it.
