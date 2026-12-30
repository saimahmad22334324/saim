<?php
declare(strict_types=1);

/**
 * All site copy lives here, taken from "THE HELPING HANDS Profile_10pg.pdf".
 * Editing this file updates both the website and the chatbot knowledge base.
 */
final class Content
{
    public const NAME = 'The Helping Hands';
    public const SUFFIX = 'Rehabilitation Center';
    public const TAGLINE = 'Hope. Healing. Recovery.';
    public const CITY = 'Karachi, Pakistan';
    public const ADDRESS = 'Dastagir Block-9, Federal B Area, Karachi';
    public const PHONES = ['0303-2748314', '0303-2243644'];
    public const HERO_LINE = 'Rediscover the joy of life.';

    /** @return array<int,array{0:string,1:string}> */
    public static function navigation(): array
    {
        return [
            ['#about', 'About'],
            ['#services', 'Services'],
            ['#programs', 'Programs'],
            ['#journey', 'Journey'],
            ['#facilities', 'Facilities'],
            ['#team', 'Team'],
            ['#book', 'Book'],
            ['#contact', 'Contact'],
        ];
    }

    /** @return array<int,string> */
    public static function marquee(): array
    {
        return [
            'Hope', 'Healing', 'Recovery', 'Compassion', 'Dignity',
            'Integrity', 'Confidentiality', 'Excellence', 'Commitment',
        ];
    }

    /** @return array<int,string> */
    public static function heroChips(): array
    {
        return ['Patient-centered care', 'Confidential & respectful', 'Family involvement'];
    }

    /** @return array<int,string> */
    public static function aboutParagraphs(): array
    {
        return [
            'The Helping Hands is a healthcare and rehabilitation facility based in Karachi, Pakistan, dedicated to supporting individuals experiencing addiction and mental health challenges.',
            'We believe every individual deserves an opportunity to live a healthy, meaningful and fulfilling life. Our approach focuses on personalized care, professional guidance, psychological support and rehabilitation.',
            'Our care philosophy recognizes the physical, emotional, psychological and social aspects of recovery. We aim to help individuals rebuild confidence, strengthen relationships and work towards a healthier future.',
        ];
    }

    /** @return array<int,string> */
    public static function commitment(): array
    {
        return [
            'Patient-centered care and individual attention',
            'Personalized treatment planning',
            'Counseling and psychological support',
            'A respectful and supportive rehabilitation environment',
            'Family guidance and involvement where appropriate',
            'Follow-up support as part of the recovery journey',
        ];
    }

    /** @return array<int,array{title:string,body:string}> */
    public static function missionVision(): array
    {
        return [
            [
                'title' => 'Our Mission',
                'body' => 'To provide compassionate, professional and patient-centered addiction treatment and rehabilitation services. We strive to empower individuals through appropriate care, counseling and ongoing support, helping them move towards healthier and more fulfilling lives.',
            ],
            [
                'title' => 'Our Vision',
                'body' => 'To become a trusted healthcare and rehabilitation institution, recognized for quality in addiction treatment, mental health support and patient care. We envision a society where people can seek help without stigma, discrimination or fear.',
            ],
        ];
    }

    /** @return array<int,array{name:string,body:string}> */
    public static function values(): array
    {
        return [
            ['name' => 'Compassion', 'body' => 'Treating every individual with kindness, empathy and respect.'],
            ['name' => 'Integrity', 'body' => 'Maintaining honesty, transparency and professional ethics.'],
            ['name' => 'Excellence', 'body' => 'Working towards safe, effective and quality-focused care.'],
            ['name' => 'Dignity', 'body' => 'Respecting each patient\'s individuality and personal worth.'],
            ['name' => 'Commitment', 'body' => 'Supporting patients throughout their recovery journey.'],
            ['name' => 'Confidentiality', 'body' => 'Handling personal information with care and respect.'],
        ];
    }

    /** @return array<int,array{no:string,title:string,body:string,icon:string}> */
    public static function services(): array
    {
        return [
            ['no' => '01', 'title' => 'Rehabilitation Services', 'icon' => 'path',
                'body' => 'Structured support to help individuals develop healthier routines, improve daily functioning and work towards recovery.'],
            ['no' => '02', 'title' => 'Counseling Services', 'icon' => 'chat',
                'body' => 'Counseling to help individuals explore emotional and personal challenges and develop positive coping strategies.'],
            ['no' => '03', 'title' => 'Psychiatric Services', 'icon' => 'mind',
                'body' => 'Psychiatric assessment and treatment support for individuals experiencing mental health concerns.'],
            ['no' => '04', 'title' => 'Emergency Support', 'icon' => 'pulse',
                'body' => 'Emergency assessment and support for urgent psychiatric or behavioral health concerns, subject to the center\'s confirmed capacity.'],
            ['no' => '05', 'title' => 'Family Support', 'icon' => 'family',
                'body' => 'Guidance to help families understand addiction and support their loved ones during treatment and recovery.'],
        ];
    }

    /** @return array<int,string> */
    public static function treatmentAreas(): array
    {
        return [
            'Drug addiction',
            'Alcohol-related problems',
            'Heroin and opioid-related addiction',
            'Cannabis-related problems',
            'Cocaine-related addiction',
            'Ice / amphetamine and crystal methamphetamine-related addiction',
            'Prescription medication dependency',
        ];
    }

    /** @return array<int,string> */
    public static function counselingAreas(): array
    {
        return [
            'Individual counseling',
            'Supportive counseling',
            'Situational counseling',
            'Personal development counseling',
            'Couple counseling',
            'Career counseling',
            'Group therapy',
            'Follow-up counseling',
        ];
    }

    /** @return array<int,array{no:string,title:string,body:string}> */
    public static function journey(): array
    {
        return [
            ['no' => '01', 'title' => 'Assessment', 'body' => 'Understanding the patient\'s history, current needs and relevant health concerns.'],
            ['no' => '02', 'title' => 'Treatment Planning', 'body' => 'Preparing an individualized plan with appropriate professional input.'],
            ['no' => '03', 'title' => 'Treatment & Rehabilitation', 'body' => 'Providing agreed care, counseling and structured rehabilitation support.'],
            ['no' => '04', 'title' => 'Personal Development', 'body' => 'Encouraging healthy routines, emotional skills and positive lifestyle choices.'],
            ['no' => '05', 'title' => 'Family Involvement', 'body' => 'Where appropriate and with the patient\'s consent, helping families understand recovery and offer support.'],
            ['no' => '06', 'title' => 'Follow-up & Aftercare', 'body' => 'Encouraging continuity of care and ongoing support after the initial treatment phase.'],
        ];
    }

    /** @return array<int,array{title:string,items:array<int,string>}> */
    public static function facilities(): array
    {
        return [
            ['title' => 'Accommodation', 'items' => ['Shared air-conditioned rooms', 'VIP ward', 'General ward', 'Accommodation facilities']],
            ['title' => 'Daily care', 'items' => ['Three daily meals with fruits', 'Timely medication administration', 'Consultant doctor services', 'Clinical psychology support']],
            ['title' => 'Structure & wellbeing', 'items' => ['Indoor games and entertainment', 'Daily exercise activities', 'Prayer facilities', 'Structured daily routine']],
        ];
    }

    /** @return array<int,array{no:string,title:string,body:string}> */
    public static function stats(): array
    {
        return [
            ['no' => '5', 'title' => 'Core services', 'body' => 'From rehabilitation to family support.'],
            ['no' => '8', 'title' => 'Counseling areas', 'body' => 'Individual, couple, group and follow-up.'],
            ['no' => '12', 'title' => 'Facility amenities', 'body' => 'Rooms, meals, medical and daily structure.'],
            ['no' => '6', 'title' => 'Journey stages', 'body' => 'Assessment through to aftercare.'],
        ];
    }

    /** @return array<int,array{name:string,role:string,photo?:string}> */
    public static function team(): array
    {
        return [
            ['name' => 'Dr. Amir Ahmed', 'role' => 'Director', 'photo' => 'img/team-amir-ahmed.jpg'],
            ['name' => 'Muhammad Irtiza', 'role' => 'Managing Director', 'photo' => 'img/team-muhammad-irtiza.jpg'],
            ['name' => 'Ahsan', 'role' => 'Administrator', 'photo' => 'img/team-ahsan.jpg'],
            ['name' => 'Dr. Shafi Mansoori', 'role' => 'Medical Team', 'photo' => 'img/team-shafi-mansoori.jpg'],
            ['name' => 'Junaid', 'role' => 'Prepared By', 'photo' => 'img/team-junaid.jpg'],
        ];
    }

    /** @return array<int,string> */
    public static function professionalCommitment(): array
    {
        return [
            'Respectful and dignified care',
            'Professional guidance and appropriate referrals',
            'Individual attention',
            'A supportive care environment',
            'Family communication where appropriate',
            'A focus on safe and responsible treatment',
        ];
    }

    /** @return array<int,array{q:string,a:string}> */
    public static function faq(): array
    {
        return [
            [
                'q' => 'How do I start treatment or book a consultation?',
                'a' => 'Begin with a conversation. Call 0303-2748314 or 0303-2243644, or send us a message through the contact form. Our team will explain the assessment step, what information to bring and what to expect next.',
            ],
            [
                'q' => 'Which addictions and conditions do you support?',
                'a' => 'Our areas of support include drug addiction, alcohol-related problems, heroin and opioid-related addiction, cannabis-related problems, cocaine-related addiction, ice/amphetamine and crystal methamphetamine-related addiction, and prescription medication dependency.',
            ],
            [
                'q' => 'Is treatment planned individually?',
                'a' => 'Yes. Every person\'s needs are different, so care begins with an assessment and an individualized plan prepared with appropriate professional input.',
            ],
            [
                'q' => 'Are detoxification and medicines provided?',
                'a' => 'Specific treatments, medicines, detoxification services and clinical protocols are determined by the center\'s qualified medical team following assessment. Our team will explain what applies in your case.',
            ],
            [
                'q' => 'Can family be involved?',
                'a' => 'Family guidance and involvement are part of our approach where appropriate and with the patient\'s consent. Family support is also available to help relatives understand addiction and support their loved one through recovery.',
            ],
            [
                'q' => 'Is my information kept private?',
                'a' => 'Confidentiality is one of our core values. Personal information is handled with care and respect.',
            ],
        ];
    }

    /** @return array<int,string> */
    public static function interests(): array
    {
        return [
            'General information',
            'Treatment & assessment',
            'Counseling support',
            'Family support',
            'Facilities & admissions',
            'Other',
        ];
    }
}