<?php

namespace EvdigiIna\Generator\Generators\Support;

class DiskCode
{
    /**
     * Set disk code for controller.
     */
    public static function setDiskCodeForController(string $name): string
    {
        return match (config('generator.image.disk')) {
            // '/images/';
            's3' => "'/".StringCase::pluralKebabCase($name)."/'",

            // 'public_path('uploads/images/');
            'public' => "public_path('uploads/".StringCase::pluralKebabCase($name)."/')",

            // 'storage_path('app/public/uploads/images/');
            default => "storage_path('app/public/uploads/".StringCase::pluralKebabCase($name)."/')",
        };
    }

    /**
     * Set disk code for cast an image.
     */
    public static function setDiskCodeForCastImage(string $model, string $field): string
    {
        $fieldFolder = str($field)->kebab()->lower()->toString();

        return match (config('generator.image.disk')) {
            // \Illuminate\Support\Facades\Storage::disk('s3')->url('images/' . $generator->image);
            's3' => "\Illuminate\Support\Facades\Storage::disk('s3')->url(\$this->".StringCase::singularCamelCase($field).'Path . $'.StringCase::singularCamelCase($model).'->'.str($field)->snake().')',

            // asset('/uploads/photos/' . $generator->image);
            'public' => "asset('/uploads/".$fieldFolder."/' . $".StringCase::singularCamelCase($model).'->'.str($field)->snake().')',

            // asset('storage/uploads/images/' . $generator->image)
            default => "asset('storage/uploads/".$fieldFolder."/' . $".StringCase::singularCamelCase($model).'->'.str($field)->snake().')',
        };
    }
}
