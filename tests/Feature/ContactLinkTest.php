<?php

namespace Tests\Feature;

use App\Models\Artist;
use App\Models\Buyer;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Support\ContactLink;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ContactLinkTest extends TestCase
{
    use RefreshDatabase;

    private const SELLER_FB = 'https://www.facebook.com/art.ist';
    private const BUYER_IG = 'https://instagram.com/bea.buys';

    private Buyer $buyer;
    private Artist $artist;
    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buyer = Buyer::create(['firstName' => 'Bea', 'lastName' => 'Buyer', 'email' => 'bea@example.test', 'password' => Hash::make('secret123'), 'status' => 'active']);
        $this->artist = Artist::create(['firstName' => 'Art', 'lastName' => 'Ist', 'email' => 'art@example.test', 'artPass' => Hash::make('secret123'), 'status' => 'active']);
        $category = Category::create(['catName' => 'Paintings']);
        $this->product = Product::create([
            'artistID' => $this->artist->artistID, 'categoryID' => $category->categoryID,
            'prodName' => 'Vase', 'prodPrice' => 100, 'prodStock' => 5, 'prodStatus' => 'available',
        ]);
    }

    private function asBuyer(): static
    {
        return $this->withSession(['user_type' => 'buyer', 'user_id' => $this->buyer->buyerID, 'user_name' => 'Bea']);
    }

    private function asArtist(?Artist $artist = null): static
    {
        $artist ??= $this->artist;

        return $this->withSession(['user_type' => 'artist', 'user_id' => $artist->artistID, 'user_name' => $artist->firstName]);
    }

    private function order(): Order
    {
        return Order::create([
            'buyerID' => $this->buyer->buyerID, 'artistID' => $this->artist->artistID, 'productID' => $this->product->productID,
            'ordQuantity' => 1, 'ordTotalPrice' => 100, 'sellerAmount' => 85, 'platformFee' => 5,
            'orderDate' => now(), 'ordStatus' => 'pending',
        ]);
    }

    public function test_buyer_can_save_a_contact_link(): void
    {
        $this->asBuyer()->put(route('buyer.profile.update'), [
            'firstName' => 'Bea', 'lastName' => 'Buyer', 'email' => 'bea@example.test', 'contactLink' => self::BUYER_IG,
        ])->assertSessionHasNoErrors();

        $this->assertSame(self::BUYER_IG, $this->buyer->fresh()->contactLink);
    }

    public function test_seller_can_save_a_contact_link(): void
    {
        $this->asArtist()->put(route('artist.profile.update'), [
            'firstName' => 'Art', 'lastName' => 'Ist', 'email' => 'art@example.test', 'contactLink' => self::SELLER_FB,
        ])->assertSessionHasNoErrors();

        $this->assertSame(self::SELLER_FB, $this->artist->fresh()->contactLink);
    }

    public function test_contact_link_must_be_a_web_address(): void
    {
        foreach (['javascript:alert(1)', 'not a link', 'ftp://example.com/x'] as $bad) {
            $this->asBuyer()->put(route('buyer.profile.update'), [
                'firstName' => 'Bea', 'lastName' => 'Buyer', 'email' => 'bea@example.test', 'contactLink' => $bad,
            ])->assertSessionHasErrors('contactLink');
        }

        $this->assertNull($this->buyer->fresh()->contactLink);
    }

    public function test_contact_link_can_be_cleared(): void
    {
        $this->buyer->update(['contactLink' => self::BUYER_IG]);

        $this->asBuyer()->put(route('buyer.profile.update'), [
            'firstName' => 'Bea', 'lastName' => 'Buyer', 'email' => 'bea@example.test', 'contactLink' => '',
        ])->assertSessionHasNoErrors();

        $this->assertNull($this->buyer->fresh()->contactLink);
    }

    public function test_logged_in_shopper_sees_seller_contact_on_product_page(): void
    {
        $this->artist->update(['contactLink' => self::SELLER_FB]);

        $this->asBuyer()->get(route('products.show', $this->product))
            ->assertOk()
            ->assertSee('href="' . self::SELLER_FB . '"', false)
            ->assertSee('Facebook');
    }

    public function test_guest_does_not_see_seller_contact(): void
    {
        $this->artist->update(['contactLink' => self::SELLER_FB]);

        $this->get(route('products.show', $this->product))
            ->assertOk()
            ->assertDontSee(self::SELLER_FB, false);
    }

    public function test_buyer_sees_seller_contact_on_their_orders(): void
    {
        $this->artist->update(['contactLink' => self::SELLER_FB]);
        $this->order();

        $this->asBuyer()->get(route('buyer.orders'))
            ->assertOk()
            ->assertSee('href="' . self::SELLER_FB . '"', false);
    }

    public function test_seller_sees_buyer_contact_only_on_orders_from_that_buyer(): void
    {
        $this->buyer->update(['contactLink' => self::BUYER_IG]);
        $this->order();

        $this->asArtist()->get(route('artist.orders'))
            ->assertOk()
            ->assertSee('href="' . self::BUYER_IG . '"', false)
            ->assertSee('Instagram');

        $otherSeller = Artist::create(['firstName' => 'Other', 'lastName' => 'Seller', 'email' => 'other@example.test', 'artPass' => 'x', 'status' => 'active']);
        $this->asArtist($otherSeller)->get(route('artist.orders'))
            ->assertOk()
            ->assertDontSee(self::BUYER_IG, false);
    }

    public function test_seller_who_buys_shares_their_contact_link_with_the_seller(): void
    {
        $this->artist->update(['contactLink' => self::SELLER_FB]);
        $buyerID = $this->artist->purchasingBuyerID();
        $this->assertSame(self::SELLER_FB, Buyer::find($buyerID)->contactLink);

        // Later profile changes reach the linked buyer profile too.
        $this->asArtist()->put(route('artist.profile.update'), [
            'firstName' => 'Art', 'lastName' => 'Ist', 'email' => 'art@example.test', 'contactLink' => 'https://m.me/art.ist',
        ])->assertSessionHasNoErrors();

        $this->assertSame('https://m.me/art.ist', Buyer::find($buyerID)->contactLink);
    }

    public function test_label_names_common_networks(): void
    {
        $this->assertSame('Facebook', ContactLink::label('https://m.facebook.com/someone'));
        $this->assertSame('Messenger', ContactLink::label('https://m.me/someone'));
        $this->assertSame('Instagram', ContactLink::label('https://www.instagram.com/someone'));
        $this->assertSame('TikTok', ContactLink::label('https://www.tiktok.com/@someone'));
        $this->assertSame('example.com', ContactLink::label('https://www.example.com/me'));
        $this->assertNull(ContactLink::label(null));
    }
}
