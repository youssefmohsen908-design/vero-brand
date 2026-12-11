<?php

namespace Tests\Unit;

use App\Services\AiStoreAssistant;
use Tests\TestCase;

class AiStoreAssistantTest extends TestCase
{
    private AiStoreAssistant $assistant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assistant = new AiStoreAssistant();
    }

    public function test_arabic_greeting_returns_arabic_welcome_for_vero(): void
    {
        $result = $this->assistant->reply('السلام عليكم');
        $this->assertStringContainsString('Vero', $result['reply']);
        $this->assertStringContainsString('أهلاً بك', $result['reply']);
        $this->assertTrue($result['local']);
    }

    public function test_english_hi_gets_an_english_reply(): void
    {
        $result = $this->assistant->reply('hi');
        $this->assertStringContainsString('welcome to vero', strtolower($result['reply']));
        $this->assertFalse(AiStoreAssistant::isArabic($result['reply']));
    }

    public function test_how_are_you_is_answered_in_the_language_of_the_question(): void
    {
        $en = $this->assistant->reply('How are you?');
        $this->assertFalse(AiStoreAssistant::isArabic($en['reply']));
        $this->assertStringContainsString('Vero', $en['reply']);

        $ar = $this->assistant->reply('كيف حالك؟');
        $this->assertTrue(AiStoreAssistant::isArabic($ar['reply']));
        $this->assertStringContainsString('Vero', $ar['reply']);
    }

    public function test_how_can_you_help_is_answered_in_the_language_of_the_question(): void
    {
        $en = $this->assistant->reply('How can you help me?');
        $this->assertFalse(AiStoreAssistant::isArabic($en['reply']));
        $this->assertStringContainsString('Vero', $en['reply']);

        $ar = $this->assistant->reply('كيف يمكنك مساعدتي؟');
        $this->assertTrue(AiStoreAssistant::isArabic($ar['reply']));
        $this->assertStringContainsString('Vero', $ar['reply']);
    }

    public function test_store_request_returns_shop_link(): void
    {
        $result = $this->assistant->reply('Show me the store');
        $this->assertSame('/shop', $result['link']);
        $this->assertStringContainsString('collection', strtolower($result['reply']));
    }

    public function test_each_clothing_section_returns_its_link(): void
    {
        $this->assertSame('/shop/men', $this->assistant->reply('عايز ملابس رجالي')['link']);
        $this->assertSame('/shop/women', $this->assistant->reply('وديني على ملابس حريمي')['link']);
        $this->assertSame('/shop/kids', $this->assistant->reply('ملابس اطفالي')['link']);
        $this->assertSame('/shop/youth', $this->assistant->reply('ملابس شبابي')['link']);
        $this->assertSame('/shop/trends', $this->assistant->reply('احدث صيحات الموضة')['link']);
        $this->assertSame('/shop/men', $this->assistant->reply('I want men clothes')['link']);
        $this->assertSame('/shop/women', $this->assistant->reply('women clothes please')['link']);
        $this->assertSame('/shop/kids', $this->assistant->reply('clothes for kids')['link']);
        $this->assertSame('/shop/trends', $this->assistant->reply('latest fashion trends')['link']);
    }

    public function test_about_request_links_to_the_about_page(): void
    {
        $this->assertSame('/about', $this->assistant->reply('من نحن')['link']);
        $this->assertSame('/about', $this->assistant->reply('about us')['link']);
    }

    public function test_unknown_english_question_gets_the_fixed_english_refusal(): void
    {
        $result = $this->assistant->reply('What is the capital of France?');
        $this->assertSame('I\'m sorry, I\'m an AI model here to answer anything related to the Vero store.', $result['reply']);
        $this->assertNull($result['link']);
    }

    public function test_unknown_arabic_question_gets_the_fixed_arabic_refusal(): void
    {
        $result = $this->assistant->reply('إيه عاصمة فرنسا؟');
        $this->assertSame('أنا آسف، أنا نموذج ذكاء اصطناعي للرد على أي شيء يخص متجر Vero.', $result['reply']);
        $this->assertNull($result['link']);
    }

    public function test_arabic_insult_gets_the_fixed_arabic_reply(): void
    {
        $result = $this->assistant->reply('انت غبي');
        $this->assertSame('مقدّر إحباطك، لكن أقدر أساعدك بخصوص متجر Vero فقط.', $result['reply']);
        $this->assertNull($result['link']);
    }

    public function test_english_insult_gets_the_english_reply(): void
    {
        $result = $this->assistant->reply('you are stupid');
        $this->assertSame('I understand your frustration, but I can only help with the Vero store.', $result['reply']);
    }

    public function test_contact_request_links_to_the_contact_page(): void
    {
        $this->assertSame('/contact', $this->assistant->reply('عايز أتواصل مع حد')['link']);
        $this->assertSame('/contact', $this->assistant->reply('How can I contact you?')['link']);
    }

    public function test_contact_details_are_only_shown_when_configured(): void
    {
        config(['vero.contact' => ['phone' => null, 'whatsapp' => null, 'email' => null, 'address' => null]]);
        $this->assertStringNotContainsString('Phone:', $this->assistant->reply('phone number')['reply']);

        config(['vero.contact' => ['phone' => '0100 000 0000', 'whatsapp' => null, 'email' => null, 'address' => null]]);
        $this->assertStringContainsString('Phone: 0100 000 0000', $this->assistant->reply('phone number')['reply']);
    }

    public function test_section_requests_return_the_section_link_in_the_question_language(): void
    {
        $this->assertSame('/complaints', $this->assistant->reply('I want to complain')['link']);
        $this->assertSame('/cart', $this->assistant->reply('open my cart')['link']);
        $this->assertTrue(AiStoreAssistant::isArabic('اهلا'));
        $this->assertFalse(AiStoreAssistant::isArabic('hello'));
    }

    public function test_size_question_does_not_invent_sizes(): void
    {
        $result = $this->assistant->reply('What sizes do you have?');
        $this->assertStringContainsString('product description', $result['reply']);
        $this->assertSame('/contact', $result['link']);
    }

    public function test_payment_answer_does_not_claim_every_method_is_enabled(): void
    {
        $result = $this->assistant->reply('هل الدفع عند الاستلام متاح؟');
        $this->assertStringContainsString('لو خيار الدفع عند الاستلام ظاهر', $result['reply']);
        $this->assertSame('/checkout', $result['link']);
    }

    public function test_availability_question_still_routes_to_the_shop(): void
    {
        $result = $this->assistant->reply('هل المنتج ده متاح؟');
        $this->assertSame('/shop', $result['link']);
    }

    public function test_exchange_requests_go_to_complaints(): void
    {
        $this->assertSame('/complaints', $this->assistant->reply('عايز استبدال المنتج')['link']);
        $this->assertSame('/complaints', $this->assistant->reply('I want to exchange my order')['link']);
    }

    public function test_who_are_you_answers_egyptian_brand_in_both_languages(): void
    {
        $ar = $this->assistant->reply('من انت؟');
        $this->assertTrue(AiStoreAssistant::isArabic($ar['reply']));
        $this->assertStringContainsString('أنا Vero، براند مصري، قطن مصري بجودة عالمية', $ar['reply']);

        $en = $this->assistant->reply('Who are you?');
        $this->assertFalse(AiStoreAssistant::isArabic($en['reply']));
        $this->assertStringContainsString("I'm Vero, an Egyptian brand: Egyptian cotton of world-class quality", $en['reply']);
    }

    public function test_identity_wins_over_a_greeting_in_the_same_message(): void
    {
        $this->assertStringContainsString('Egyptian brand', $this->assistant->reply('hi, who are you?')['reply']);
        $this->assertStringContainsString('براند مصري', $this->assistant->reply('مرحبا من انت')['reply']);
    }

    public function test_owner_is_a_businessman_who_wants_to_stay_anonymous(): void
    {
        foreach (['من صاحبك؟', 'مين صاحب المتجر', 'Who owns Vero?', 'Who is the owner?', 'who made you'] as $question) {
            $reply = $this->assistant->reply($question)['reply'];
            $this->assertTrue(
                str_contains($reply, 'رجل أعمال') || str_contains($reply, 'businessman'),
                "Owner answer missing for: {$question}"
            );
            $this->assertStringNotContainsString('Vero assistant', $reply);
        }

        $this->assertTrue(AiStoreAssistant::isArabic($this->assistant->reply('من صاحبك')['reply']));
        $this->assertFalse(AiStoreAssistant::isArabic($this->assistant->reply('Who owns Vero?')['reply']));
    }

    public function test_intro_says_ai_assistant_of_the_vero_brand(): void
    {
        $this->assertStringContainsString('مساعد ذكاء اصطناعي لبراند Vero', $this->assistant->reply('مرحبا')['reply']);
        $this->assertStringContainsString('AI assistant of the Vero brand', $this->assistant->reply('hello')['reply']);
        $this->assertStringContainsString('AI assistant of the Vero brand', $this->assistant->reply('how can you help me?')['reply']);
    }

    public function test_returns_questions_go_to_complaints_in_the_question_language(): void
    {
        $ar = $this->assistant->reply('عايز اعمل مرتجع');
        $this->assertSame('/complaints', $ar['link']);
        $this->assertTrue(AiStoreAssistant::isArabic($ar['reply']));

        $en = $this->assistant->reply('What is your return policy?');
        $this->assertSame('/complaints', $en['link']);
        $this->assertFalse(AiStoreAssistant::isArabic($en['reply']));
    }
}
