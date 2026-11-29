<?php
declare(strict_types=1);

check('NAP ID มีเว้นวรรค', \NapLab\NapHnMap::normalize(' D4-2099- 000001 '), 'D4-2099-000001');
check('NAP ID มี NBSP / zero-width', \NapLab\NapHnMap::normalize("D4-2099\u{00A0}-000001\u{200B}"), 'D4-2099-000001');
