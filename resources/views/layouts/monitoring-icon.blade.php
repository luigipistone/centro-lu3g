<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="shrink-0">
@switch($icon)
@case('dashboard')<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>@break
@case('users')<circle cx="9" cy="7" r="3"/><path d="M3 21v-3a6 6 0 0 1 12 0v3M16 4a3 3 0 0 1 0 6m3 3a5 5 0 0 1 2 5v3"/>@break
@case('briefcase')<rect x="3" y="7" width="18" height="14" rx="2"/><path d="M8 7V4h8v3M3 13h18"/>@break
@case('check')<rect x="3" y="3" width="18" height="18" rx="2"/><path d="m7 12 3 3 7-7"/>@break
@case('mail')<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 6 9 7 9-7"/>@break
@case('calendar')<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v4m10-4v4M3 10h18"/>@break
@case('file')<path d="M6 3h8l4 4v14H6zM14 3v5h4M9 12h6m-6 4h6"/>@break
@case('key')<circle cx="8" cy="9" r="4"/><path d="m11 12 9 9m-4-4 3-3m-6 0 3-3"/>@break
@case('bookmark')<path d="M6 3h12v18l-6-5-6 5z"/>@break
@case('tool')<path d="M14 6a5 5 0 0 0-7 6L3 16a3 3 0 0 0 4 4l4-4a5 5 0 0 0 6-7l-3 3-3-3z"/>@break
@case('bell')<path d="M18 8a6 6 0 0 0-12 0c0 9-3 9-3 9h18s-3 0-3-9M10 21h4"/>@break
@case('settings')<circle cx="12" cy="12" r="3"/><path d="m12 2 2 4 4-1 1 4 3 3-3 3-1 4-4-1-2 4-2-4-4 1-1-4-3-3 3-3 1-4 4 1z"/>@break
@case('logout')<path d="M10 3H4v18h6m4-14 5 5-5 5m-6-5h11"/>@break
@default<rect x="3" y="4" width="18" height="13" rx="2"/><path d="M8 21h8m-4-4v4M7 11h3l2-4 2 5h3"/>
@endswitch
</svg>
