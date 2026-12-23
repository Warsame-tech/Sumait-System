<?php
return [
    // Scheduling labels, not recommended clinical doses. Null requires an explicit quantity.
    'frequencies' => ['OD' => ['Once daily', 1], 'OD Mor.' => ['Once daily, morning', 1], 'BD' => ['Twice daily', 2], 'TID' => ['Three times daily', 3], 'QID' => ['Four times daily', 4], 'SOS' => ['As needed', null], 'PRN' => ['As needed', null], 'weekly' => ['Once weekly', null], 'custom' => ['Custom schedule', null]],
];
