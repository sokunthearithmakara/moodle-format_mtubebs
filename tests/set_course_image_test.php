<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace format_mtubebs;

use format_mtubebs\external\set_course_image;

/**
 * Tests for the course image upload.
 *
 * @package    format_mtubebs
 * @category   test
 * @copyright  2026 Sokunthearith Makara <sokunthearithmakara@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \format_mtubebs\external\set_course_image
 */
final class set_course_image_test extends \core_external\tests\externallib_testcase {
    /** @var string A 1 x 1 PNG image. */
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=';

    /**
     * Create a course and log in as a user who can edit it.
     *
     * @return \stdClass
     */
    protected function create_course(): \stdClass {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course(['format' => 'mtubebs']);
        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'editingteacher'));
        return $course;
    }

    /**
     * Upload a course image.
     *
     * @param \stdClass $course
     * @param string $filename
     * @param string $content Raw file content.
     * @return array
     */
    protected function upload(\stdClass $course, string $filename, string $content): array {
        return set_course_image::execute((int) $course->id, $filename, base64_encode($content));
    }

    /**
     * Name of the stored course image, or null.
     *
     * @param \stdClass $course
     * @return string|null
     */
    protected function stored_name(\stdClass $course): ?string {
        $files = get_file_storage()->get_area_files(
            \context_course::instance($course->id)->id,
            'course',
            'overviewfiles',
            0,
            'id',
            false
        );
        return $files ? reset($files)->get_filename() : null;
    }

    /**
     * An image of a type the site accepts is stored.
     */
    public function test_accepted_image_is_stored(): void {
        $course = $this->create_course();

        $result = $this->upload($course, 'cover.png', base64_decode(self::PNG));

        $this->assertTrue($result['success']);
        $this->assertSame('cover.png', $this->stored_name($course));
    }

    /**
     * A type the administrator removed from the course overview files types is refused.
     */
    public function test_type_the_site_does_not_accept_is_refused(): void {
        set_config('courseoverviewfilesext', '.jpg');
        $course = $this->create_course();

        $this->expectException(\moodle_exception::class);
        try {
            $this->upload($course, 'cover.png', base64_decode(self::PNG));
        } finally {
            $this->assertNull($this->stored_name($course));
        }
    }

    /**
     * A type outside the web images is refused even when the site accepts all file types.
     */
    public function test_non_image_is_refused_when_all_types_are_accepted(): void {
        set_config('courseoverviewfilesext', '*');
        $course = $this->create_course();

        $this->expectException(\moodle_exception::class);
        $this->upload($course, 'page.html', '<html><script>alert(1)</script></html>');
    }

    /**
     * Content of another type than its file name says is refused.
     *
     * @param string $filename
     * @param string $content
     * @dataProvider mismatched_content_provider
     */
    public function test_content_of_another_type_is_refused(string $filename, string $content): void {
        $course = $this->create_course();

        $this->expectException(\moodle_exception::class);
        try {
            $this->upload($course, $filename, $content);
        } finally {
            $this->assertNull($this->stored_name($course));
        }
    }

    /**
     * Data provider for test_content_of_another_type_is_refused.
     *
     * @return array[]
     */
    public static function mismatched_content_provider(): array {
        return [
            'HTML named as an SVG' => ['cover.svg', '<html><script>alert(1)</script></html>'],
            'PNG named as a JPEG' => ['cover.jpg', base64_decode(self::PNG)],
            'gzipped SVG' => ['cover.svgz', gzencode('<svg xmlns="http://www.w3.org/2000/svg"/>')],
        ];
    }

    /**
     * Only the web image types that the site accepts are offered.
     */
    public function test_accepted_extensions(): void {
        global $CFG;
        require_once($CFG->dirroot . '/course/format/mtubebs/lib.php');
        $course = $this->create_course();

        set_config('courseoverviewfilesext', '.png,.pdf');
        $this->assertSame(['.png'], format_mtubebs_course_image_accepted_extensions((int) $course->id));

        set_config('courseoverviewfileslimit', 0);
        $this->assertSame([], format_mtubebs_course_image_accepted_extensions((int) $course->id));
    }
}
