<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class OrderItem extends Model {protected $fillable=['product_id','variant_id','product_name','unit_price','quantity','selected_color','selected_size'];protected $casts=['unit_price'=>'decimal:2'];}
