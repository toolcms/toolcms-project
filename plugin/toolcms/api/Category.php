<?php

namespace plugin\toolcms\api;

use plugin\toolcms\app\model\Category as CategoryModel;

class Category
{
    /**
     * Get the category list
     * @param array $where Conditions
     * @param int $limit Number of items
     * @param string $orderBy Sort field
     * @param string $sort Sort direction
     * @return array
     */
    public static function getList($where = [], $limit = 0, $orderBy = 'sort', $sort = 'desc')
    {
        $query = CategoryModel::where('status', 1);
        
        // Add query conditions
        if (isset($where['parent_id'])) {
            $query->where('parent_id', $where['parent_id']);
        }
        
        if (isset($where['id'])) {
            $query->where('id', $where['id']);
        }
        
        // Set the sort order
        $query->orderBy($orderBy, $sort);
        
        // If a limit is set
        if ($limit > 0) {
            $query->limit($limit);
        }
        
        return $query->get()->toArray();
    }
    
    /**
     * Get the category tree
     * @param int $parentId Parent ID
     * @return array
     */
    public static function getCategoryTree($parentId = 0)
    {
        $categories = CategoryModel::where('status', 1)
            ->orderBy('sort', 'desc')
            ->get();
            
        return self::buildCategoryTree($categories, $parentId);
    }
    
    /**
     * Build the category tree
     * @param $categories object Category list
     * @param int $parentId Parent ID
     * @return array
     */
    private static function buildCategoryTree($categories, $parentId = 0)
    {
        $tree = [];
        
        foreach ($categories as $category) {
            if ($category->parent_id == $parentId) {
                $children = self::buildCategoryTree($categories, $category->id);
                if ($children) {
                    $category->children = $children;
                }
                
                $tree[] = $category;
            }
        }
        
        return $tree;
    }
    
    /**
     * Get category detail
     * @param int $id Category ID
     * @return array|null
     */
    public static function getDetail($id)
    {
        $category = CategoryModel::where('id', $id)
            ->where('status', 1)
            ->first();
            
        if (!$category) {
            return null;
        }
        
        return $category->toArray();
    }
    
    /**
     * Get the parent-category path
     * @param int $categoryId Current category ID
     * @return array
     */
    public static function getParentPath($categoryId)
    {
        $path = [];
        $category = CategoryModel::find($categoryId);
        
        if (!$category) {
            return $path;
        }
        
        $path[] = $category->toArray();
        
        if ($category->parent_id > 0) {
            $parentPath = self::getParentPath($category->parent_id);
            $path = array_merge($parentPath, $path);
        }
        
        return $path;
    }
} 