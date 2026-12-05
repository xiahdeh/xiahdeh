<?php

namespace Modules\Scans\Tests;

use Illuminate\Support\Facades\Mail;
use Modules\Scans\Domain\Support\RadarImage;
use Modules\Scans\Mail\ScheduleReportMail;
use Tests\TestCase;

class MailRadarTest extends TestCase
{
    private const SCORES = ['quality' => 66, 'responsibility' => 76, 'sobriety' => 67, 'accessibility' => 85, 'performance' => 74, 'efficiency' => 83, 'visibility' => 65, 'security' => 50, 'stability' => 20, 'conformity' => 80];

    public function test_the_web_chart_is_a_png_of_the_size_of_the_page_chart_at_double_density(): void
    {
        $picture = getimagesizefromstring(RadarImage::png(self::SCORES, 'fr'));

        $this->assertSame([RadarImage::WIDTH * 2, RadarImage::HEIGHT * 2, IMAGETYPE_PNG], [$picture[0], $picture[1], $picture[2]]);
        $this->assertNotFalse(getimagesizefromstring(RadarImage::png([], 'xx')), 'a missing score or an unknown language still draws');
    }

    public function test_the_picture_travels_inside_the_sent_message(): void
    {
        Mail::mailer('array')->to('pierre@dupont.fr')->send(new ScheduleReportMail('example.com', 'https://app.test/x', self::SCORES, null, []));

        $raw = (string) Mail::mailer('array')->getSymfonyTransport()->messages()->first()->getOriginalMessage()->toString();

        $this->assertStringContainsString('cid:radar@xiahdeh', $raw);
        $this->assertStringContainsString('Content-ID: <radar@xiahdeh>', $raw);
        $this->assertStringContainsString('image/png', $raw);
    }
}
