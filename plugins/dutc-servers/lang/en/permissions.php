<?php

// Subuser permissions (Pelican reads <group>_title, <group>_desc and <group>_<permission>).
return [
    'splitter_title' => 'Server Splitter',
    'splitter_desc' => 'Permissions that let a user split this server into new servers, and delete those again.',
    'splitter_create' => 'Allows a user to make a new server from part of this server\'s memory, disk and CPU.',
    'splitter_delete' => 'Allows a user to delete servers split from this one, which gives their memory, disk and CPU back.',
];
