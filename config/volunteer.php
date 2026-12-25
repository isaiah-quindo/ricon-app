<?php

/*
| Options for the volunteer application form. The form, its validation and the tests all
| read from here. The roles themselves live in the volunteer_roles table.
*/

return [

    'max_preferred_roles' => 3,

    // Where profile photos are kept: S3, or this computer during local development.
    'photo_disk' => env('VOLUNTEER_PHOTO_DISK', env('APP_ENV') === 'local' ? 'local' : 's3'),

    // When someone can help at a race: name, hours.
    'times' => [
        'overnight' => ['Overnight', '12 AM to 6 AM'],
        'morning'   => ['Morning', '6 AM to 12 PM'],
        'afternoon' => ['Afternoon', '12 PM to 6 PM'],
        'evening'   => ['Evening', '6 PM to 12 AM'],
    ],

    'role_categories' => [
        'course'  => 'Course & Trail',
        'ops'     => 'Operations & Logistics',
        'medical' => 'Medical & Safety',
        'media'   => 'Media & Comms',
        'finish'  => 'Finish Line',
        'others'  => 'Others',
    ],

    'options' => [
        'shirt_size'      => ['XS', 'S', 'M', 'L', 'XL', 'XXL'],

        'running_experience' => ['Recreational Runner', 'Road Runner', 'Trail Runner', 'Ultra Runner', 'Running Coach', 'Running Club / Community Member', 'Not a Runner'],
        'years_running'      => ['Less than 1 year', '1–2 years', '3–5 years', '6–10 years', 'More than 10 years'],
        'longest_trail_run'  => ['Less than 10 KM', '10–20 KM', '21–30 KM', '31–50 KM', '51–80 KM', '81–100 KM', 'More than 100 KM', 'No Trail Running Experience'],
        'longest_distance'   => ['5 KM', '10 KM', '21 KM', '42 KM', '50 KM', '60 KM', '80 KM', '100 KM', 'More than 100 KM'],

        'previous_event_experience' => ['Trail Running Event', 'Road Running Event', 'Cycling Event', 'Outdoor / Adventure Event', 'Other Sports Event', 'Non-Sports Event', 'No Previous Event Experience'],
        'previous_volunteer_roles'  => ['Aid Station Crew', 'Course Marshal', 'Traffic & Parking Marshal', 'Registration / Check-in', 'Race Kit Distribution', 'Drop Bag Coordinator', 'Sweeper', 'Timing / Results', 'Medical / First Aid', 'Photography', 'Videography', 'Radio / Communications', 'Logistics', 'Team Leader / Coordinator'],
        'skills_certifications'     => ['First Aid Certified', 'CPR Certified', 'Radio Communication', 'GPS / Navigation', 'Map Reading', 'Driving', 'Motorcycle Riding', 'Hiking / Mountaineering', 'Photography', 'Videography', 'Drone Operation', 'Crowd / Traffic Management', 'Event Logistics', 'None'],
        'physical_readiness'        => ['Comfortable working outdoors', 'Comfortable in changing weather', 'Comfortable standing/walking long periods', 'Comfortable in remote/trail locations', 'Able to complete required shift', 'Willing to do physically demanding tasks'],

        'heard_from' => ['A friend or club', 'Facebook or Instagram', 'I ran a RiCON race', 'I volunteered before', 'Other'],
    ],

];
