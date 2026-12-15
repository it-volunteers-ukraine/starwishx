<?php

/**
 * launchpad/v1/opportunities as the form and the list call it: fields that
 * aren't strings, text kept as typed, whose post a save may touch, what each
 * refusal answers, the document a save replaces, and the list's total.
 *
 * File: tests/php/Launchpad/OpportunitiesRestTest.php
 */

declare(strict_types=1);

namespace Starwishx\Tests\Launchpad;

final class OpportunitiesRestTest extends LaunchpadTestCase
{
    /** @return array<string, array{string}> */
    public static function textFields(): array
    {
        $fields = ['title', 'company', 'sourcelink', 'application_form', 'description', 'requirements', 'details'];
        return array_combine($fields, array_map(static fn(string $field): array => [$field], $fields));
    }

    /**
     * An array used to reach sanitize_text_field() or the service: a 500, or
     * "Array" saved.
     *
     * @dataProvider textFields
     */
    public function test_a_text_field_that_is_an_array_is_refused(string $field): void
    {
        $this->contributor();

        $response = $this->rest('POST', 'opportunities', $this->form([$field => ['a', 'b']]));

        $this->assertSame([422, 'invalid_data', [$field]], self::refusal($response));
    }

    public function test_text_is_kept_as_typed(): void
    {
        $this->contributor();
        $title = 'Path C:\new\table, "quoted" and it\'s kept';
        $text  = 'A backslash \ and a \n that is not a line break, in a text of enough length.';

        $response = $this->rest('POST', 'opportunities', $this->form([
            'title'       => $title,
            'company'     => 'AT\T',
            'description' => $text,
            'details'     => $text,
        ]));

        $this->assertSame(200, $response->get_status());
        $id = $response->get_data()['id'];
        $saved = $this->rest('GET', "opportunities/{$id}")->get_data();
        $this->assertSame(
            [$title, 'AT\T', $text, $text],
            [$saved['title'], $saved['company'], $saved['description'], $saved['details']]
        );
    }

    public function test_only_someone_who_may_post_can_save(): void
    {
        $this->contributor(isComplete: false);
        $this->assertSame([403, 'profile_incomplete', []], self::refusal($this->rest('POST', 'opportunities', $this->form())));
    }

    public function test_another_authors_post_is_out_of_reach(): void
    {
        $this->contributor();
        $theirs = $this->opportunity(['post_title' => 'Theirs']);
        $this->contributor();

        $this->assertSame(403, $this->rest('PUT', "opportunities/{$theirs}", $this->form())->get_status());
        $this->assertSame(403, $this->rest('POST', "opportunities/{$theirs}/status", ['status' => 'pending'])->get_status());

        // An id in the body is not the route's: this creates a post.
        $created = $this->rest('POST', 'opportunities', $this->form(['id' => $theirs]));
        $this->assertSame(200, $created->get_status());
        $this->assertNotSame($theirs, $created->get_data()['id']);
        $this->assertSame('Theirs', get_post($theirs)->post_title);
    }

    public function test_a_body_id_does_not_replace_the_one_in_the_url(): void
    {
        $this->contributor();
        $theirs = $this->opportunity(['post_title' => 'Theirs']);
        $this->contributor();
        $mine = $this->opportunity(['post_title' => 'Mine']);

        $response = $this->rest('PUT', "opportunities/{$mine}", $this->form(['id' => $theirs]));

        $this->assertSame($mine, $response->get_data()['id']);
        $this->assertSame('Theirs', get_post($theirs)->post_title);
    }

    public function test_only_a_draft_can_be_submitted(): void
    {
        $this->contributor();
        $pending = $this->opportunity(['post_status' => 'pending']);

        $response = $this->rest('POST', "opportunities/{$pending}/status", ['status' => 'pending']);

        $this->assertSame([409, 'invalid_transition', []], self::refusal($response));
    }

    public function test_an_incomplete_draft_is_not_submitted(): void
    {
        $this->contributor();
        $draft = $this->opportunity(['post_title' => 'Short', 'post_content' => '']);

        $response = $this->rest('POST', "opportunities/{$draft}/status", ['status' => 'pending']);

        $this->assertSame(
            [422, 'incomplete_opportunity', ['title', 'description', 'company', 'sourcelink', 'category', 'beneficiaries']],
            self::refusal($response)
        );
        $this->assertSame('draft', get_post_status($draft));
    }

    /**
     * The old document used to be deleted while the save could still fail:
     * the rollback brought its row back, but the file was gone. So it's the
     * deletion that is checked here, not the row.
     */
    public function test_a_failed_save_keeps_the_old_document(): void
    {
        $this->contributor();
        $old = $this->upload();
        $id  = $this->rest('POST', 'opportunities', $this->form(['document_id' => $old]))->get_data()['id'];
        $new = $this->upload();
        $deleted = did_action('delete_attachment');

        $response = $this->rest('PUT', "opportunities/{$id}", $this->form([
            'title'       => 'Short',
            'status'      => 'pending',
            'document_id' => $new,
        ]));

        $this->assertSame([422, 'incomplete_opportunity', ['title']], self::refusal($response));
        $this->assertSame($deleted, did_action('delete_attachment'), 'a file was deleted');
        $this->assertSame($old, (int) get_post_meta($id, 'opportunity_document', true));
        $this->assertSame('A grant for small farms in the region', get_post($id)->post_title);
        // Not claimed: the next attempt can attach it, or the cron removes it.
        $this->assertNotEmpty(get_post_meta($new, '_launchpad_temp_upload', true));
    }

    public function test_a_save_replaces_the_document(): void
    {
        $this->contributor();
        $old = $this->upload();
        $id  = $this->rest('POST', 'opportunities', $this->form(['document_id' => $old]))->get_data()['id'];
        $new = $this->upload();

        $this->rest('PUT', "opportunities/{$id}", $this->form(['document_id' => $new]));

        $this->assertNull(get_post($old));
        $this->assertSame($new, (int) get_post_meta($id, 'opportunity_document', true));
        $this->assertSame('', get_post_meta($new, '_launchpad_temp_upload', true));
    }

    public function test_someone_elses_upload_is_not_attached(): void
    {
        $this->contributor();
        $theirs = $this->upload();
        $this->contributor();

        $id = $this->rest('POST', 'opportunities', $this->form(['document_id' => $theirs]))->get_data()['id'];

        $this->assertSame('', get_post_meta($id, 'opportunity_document', true));
    }

    /** WP_Query counts nothing on a page past the end; the list still knows. */
    public function test_the_total_is_the_same_on_every_page(): void
    {
        $this->contributor();
        $this->opportunity(); // someone else's
        $this->contributor();
        for ($i = 0; $i < 5; $i++) {
            $this->opportunity();
        }

        $pages = [];
        foreach ([1, 2, 3] as $page) {
            $data = $this->rest('GET', 'opportunities', ['page' => $page, 'per_page' => 4])->get_data();
            $pages[] = [count($data['items']), $data['total'], $data['total_pages']];
        }

        $this->assertSame([[4, 5, 2], [1, 5, 2], [0, 5, 2]], $pages);
    }

    public function test_the_list_takes_statuses(): void
    {
        $this->contributor();
        $draft = $this->opportunity();
        $this->opportunity(['post_status' => 'publish']);

        $data = $this->rest('GET', 'opportunities', ['statuses' => ['draft']])->get_data();

        $this->assertSame([[$draft], 1], [array_column($data['items'], 'id'), $data['total']]);
        $this->assertSame(422, $this->rest('GET', 'opportunities', ['statuses' => ['trash']])->get_status());
    }
}
