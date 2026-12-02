@php
    $channel = trim((string) ($channel ?? 'Direct'));
    $cLower = strtolower($channel);
@endphp

@if(str_contains($cLower, 'google ads'))
    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-black bg-amber-100 text-amber-900 border border-amber-300 shadow-2xs" title="Google Ads / Paid Search">
        <i class="bi bi-google text-amber-600" aria-hidden="true"></i> Google Ads
    </span>
@elseif(str_contains($cLower, 'meta ads') || str_contains($cLower, 'facebook ads') || str_contains($cLower, 'instagram ads'))
    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-black bg-blue-100 text-blue-900 border border-blue-300 shadow-2xs" title="Meta / Facebook / Instagram Ads">
        <i class="bi bi-meta text-blue-600" aria-hidden="true"></i> Meta Ads
    </span>
@elseif(str_contains($cLower, 'instagram'))
    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-pink-100 text-pink-900 border border-pink-300 shadow-2xs" title="Instagram Traffic">
        <i class="bi bi-instagram text-pink-600" aria-hidden="true"></i> Instagram
    </span>
@elseif(str_contains($cLower, 'facebook'))
    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-blue-50 text-blue-800 border border-blue-200 shadow-2xs" title="Facebook Traffic">
        <i class="bi bi-facebook text-blue-600" aria-hidden="true"></i> Facebook
    </span>
@elseif(str_contains($cLower, 'tiktok'))
    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-slate-900 text-white shadow-2xs" title="TikTok Traffic">
        <i class="bi bi-tiktok text-rose-400" aria-hidden="true"></i> {{ str_contains($cLower, 'ads') ? 'TikTok Ads' : 'TikTok' }}
    </span>
@elseif(str_contains($cLower, 'youtube'))
    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-rose-50 text-rose-800 border border-rose-200" title="YouTube Referral">
        <i class="bi bi-youtube text-rose-600" aria-hidden="true"></i> YouTube
    </span>
@elseif(str_contains($cLower, 'linkedin'))
    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-sky-50 text-sky-800 border border-sky-200" title="LinkedIn Traffic">
        <i class="bi bi-linkedin text-sky-600" aria-hidden="true"></i> LinkedIn
    </span>
@elseif(str_contains($cLower, 'twitter') || $cLower === 'x')
    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-800 border border-slate-300" title="X / Twitter Traffic">
        <i class="bi bi-twitter-x text-slate-700" aria-hidden="true"></i> X (Twitter)
    </span>
@elseif(str_contains($cLower, 'bing'))
    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-cyan-100 text-cyan-900 border border-cyan-300 shadow-2xs" title="Microsoft / Bing Ads">
        <i class="bi bi-microsoft text-cyan-700" aria-hidden="true"></i> Bing Ads
    </span>
@elseif(str_contains($cLower, 'social'))
    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-pink-50 text-pink-800 border border-pink-200" title="Organic Social Media">
        <i class="bi bi-share-fill text-pink-600" aria-hidden="true"></i> Social Organic
    </span>
@elseif(str_contains($cLower, 'organic'))
    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-800 border border-emerald-200" title="Organic Search Engine">
        <i class="bi bi-search text-emerald-600" aria-hidden="true"></i> Organic Search
    </span>
@elseif(str_contains($cLower, 'email'))
    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-indigo-50 text-indigo-800 border border-indigo-200" title="Email Marketing / Newsletter">
        <i class="bi bi-envelope-fill text-indigo-600" aria-hidden="true"></i> Email
    </span>
@elseif(str_contains($cLower, 'referral'))
    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-purple-50 text-purple-800 border border-purple-200" title="External Referral Website">
        <i class="bi bi-link-45deg text-purple-600" aria-hidden="true"></i> Referral
    </span>
@else
    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-700 border border-slate-200" title="Direct Visitor / Bookmark">
        <i class="bi bi-globe2 text-slate-500" aria-hidden="true"></i> Direct
    </span>
@endif
