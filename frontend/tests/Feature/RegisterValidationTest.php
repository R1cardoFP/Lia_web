<?php

namespace Tests\Feature;

use Tests\TestCase;

class RegisterValidationTest extends TestCase
{
    public function test_registration_requires_phone_but_not_course_or_identifier()
    {
        $response = $this->from('/register')->post('/register', [
            'name' => 'Ana Silva',
            'email' => 'ana@example.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $response->assertRedirect('/register')
            ->assertSessionHasErrors(['phone'])
            ->assertSessionDoesntHaveErrors(['course', 'student_number']);
    }

    public function test_registration_rejects_a_phone_number_that_is_not_nine_digits()
    {
        $response = $this->from('/register')->post('/register', [
            'name' => 'Ana Silva',
            'email' => 'ana@example.test',
            'phone' => '91234567',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $response->assertRedirect('/register')
            ->assertSessionHasErrors(['phone']);
    }

    public function test_registration_form_shows_phone_but_not_course_or_identifier()
    {
        $response = $this->get('/register');

        $response->assertOk()
            ->assertSee('name="phone"', false)
            ->assertDontSee('name="course"', false)
            ->assertDontSee('name="student_number"', false);
    }
}
